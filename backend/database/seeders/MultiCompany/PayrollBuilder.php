<?php

namespace Database\Seeders\MultiCompany;

use App\Models\BankExport;
use App\Models\BankFormat;
use App\Models\CompanySetting;
use App\Models\Employee;
use App\Models\PayrollGroup;
use App\Models\PayrollRun;
use App\Models\PayrollSetting;
use App\Models\Payslip;
use App\Models\User;
use App\Payroll\ApproveRun;
use App\Payroll\BankFormats\BankFileWriter;
use App\Payroll\BankFormats\PrepareBankFile;
use App\Payroll\CalculateRun;
use App\Payroll\Calculation\RulesRegistry;
use App\Payroll\CreateDraftRun;
use App\Payroll\PayCalendar;
use App\Payroll\RunIssues;
use App\Support\Activity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * Payroll runs through the app's own steps: draft (inputs gathered), calculated, sent for
 * review, warnings reviewed with a note, second review where the country requires it, then
 * approved with payslips. Only periods that a tax rule version covers are run, so a country
 * whose rules for the current tax year are not loaded yet keeps its older runs only.
 *
 * Per group: the latest `approved` finished periods are approved (oldest first), and the
 * current period is left at the `current` status (draft, calculated or in_review).
 */
final class PayrollBuilder
{
    public function __construct(
        private readonly CreateDraftRun $create,
        private readonly CalculateRun $calculate,
        private readonly ApproveRun $approve,
        private readonly RunIssues $issues,
        private readonly RulesRegistry $rules,
        private readonly PrepareBankFile $prepare,
        private readonly BankFileWriter $writer,
    ) {}

    public function build(SeedContext $context): void
    {
        $runs = $context->spec['payroll']['runs'] ?? null;
        if ($runs === null) {
            return;
        }

        $preparer = $context->payroll();
        $approver = $context->owner()->id === $preparer->id ? ($context->holderOf('hr_admin') ?? $preparer) : $context->owner();

        SeedContext::actingAs($preparer, function () use ($context, $runs, $preparer, $approver): void {
            foreach ($context->payrollGroups as $name => $group) {
                if (in_array($name, $runs['skip_groups'] ?? [], true)) {
                    continue;
                }

                $periods = $this->periods($group);
                $finished = array_values(array_filter($periods, fn (array $period): bool => $period['pay_date'] < now()->toDateString()));
                $approvedRuns = [];

                foreach (array_reverse(array_slice($finished, 0, $runs['approved'])) as $period) {
                    $approvedRuns[] = $this->approvedRun($group, $period, $preparer, $approver);
                }

                $upcoming = $this->upcoming($group);
                if (($runs['current'] ?? null) !== null && $upcoming !== null) {
                    $this->openRun($group, $upcoming, $preparer, $runs['current']);
                }

                if (($format = $context->spec['payroll']['bank_format'] ?? null) !== null && $approvedRuns !== [] && $format['country'] === $group->country_code) {
                    $this->bankFiles($context, $format, $approvedRuns, $preparer);
                }
            }
        });
    }

    /**
     * Periods the rules cover, newest first, from the current one back about a year and a half.
     *
     * @return list<array{start: string, end: string, pay_date: string, input_cutoff: string}>
     */
    private function periods(PayrollGroup $group): array
    {
        $schedule = $group->schedule(PayrollSetting::query()->where('country_code', $group->country_code)->first());
        $calendar = new PayCalendar($schedule, CompanySetting::current()?->work_days ?? [1, 2, 3, 4, 5]);
        $start = $calendar->startOfPeriodContaining(CarbonImmutable::today());
        $periods = [];

        for ($i = 0; $i < 80 && $start->greaterThan(CarbonImmutable::today()->subMonths(18)); $i++) {
            $period = $calendar->periodsFrom($start, 1)[0];
            if ($this->rules->for($group->country_code, CarbonImmutable::parse($period['end'])) !== null) {
                $periods[] = $period;
            }
            $start = $calendar->startOfPeriodContaining($start->subDay());
        }

        return $periods;
    }

    /**
     * The next period still to be paid, if the rules cover it.
     *
     * @return array{start: string, end: string, pay_date: string, input_cutoff: string}|null
     */
    private function upcoming(PayrollGroup $group): ?array
    {
        $schedule = $group->schedule(PayrollSetting::query()->where('country_code', $group->country_code)->first());
        $calendar = new PayCalendar($schedule, CompanySetting::current()?->work_days ?? [1, 2, 3, 4, 5]);

        foreach ($calendar->periodsFrom(CarbonImmutable::today(), 2) as $period) {
            if ($period['pay_date'] >= now()->toDateString()) {
                return $this->rules->for($group->country_code, CarbonImmutable::parse($period['end'])) === null ? null : $period;
            }
        }

        return null;
    }

    /**
     * @param  array{start: string, end: string, pay_date: string}  $period
     */
    private function approvedRun(PayrollGroup $group, array $period, User $preparer, User $approver): PayrollRun
    {
        $run = $this->create->handle($group, CarbonImmutable::parse($period['start']), $preparer);

        // Gathering takes everyone current; a past period only pays people who had started by its end.
        $run->lines()->whereIn('employee_id', Employee::query()->where('start_date', '>', $period['end'])->select('id'))->delete();

        $run = $this->calculate->handle($run);
        $this->sendForReview($run);
        $this->reviewWarnings($run, $preparer);

        $previous = $this->issues->previousGross($run);
        $blocking = $run->lines()->where('included', true)->get()
            ->flatMap(fn ($line) => collect($this->issues->forLine($line, $previous))->where('severity', 'blocking')->map(fn (array $issue): string => "{$line->employee_name}: {$issue['message']}"));
        if ($blocking->isNotEmpty()) {
            throw new \RuntimeException("{$group->name} {$period['start']} cannot be approved: ".$blocking->implode('; '));
        }

        if ($run->requiresSecondReview()) {
            SeedContext::actingAs($approver, fn () => $this->approve->secondReview($run, $approver));
        }
        SeedContext::actingAs($approver, fn () => $this->approve->approve($run->refresh(), $approver, 'Checked against last month and the starters and leavers list.'));

        // The run happened before its pay date, not today.
        $when = Carbon::parse($period['pay_date'])->subDays(3)->setTime(15, 30);
        $run->forceFill([
            'created_at' => $when->copy()->subDays(2), 'inputs_gathered_at' => $when->copy()->subDays(2),
            'approved_at' => $when, 'second_reviewed_at' => $run->second_reviewed_at ? $when->copy()->subHours(3) : null,
        ])->saveQuietly();
        Payslip::query()->where('payroll_run_id', $run->id)->update(['issued_at' => $when]);

        return $run->refresh();
    }

    /**
     * @param  array{start: string}  $period
     */
    private function openRun(PayrollGroup $group, array $period, User $preparer, string $status): void
    {
        $run = $this->create->handle($group, CarbonImmutable::parse($period['start']), $preparer);

        if ($status === PayrollRun::DRAFT) {
            return;
        }

        $run = $this->calculate->handle($run);

        if ($status === PayrollRun::IN_REVIEW) {
            $this->sendForReview($run);
        }
    }

    private function sendForReview(PayrollRun $run): void
    {
        $run->forceFill(['status' => PayrollRun::IN_REVIEW])->save();
        Activity::record('payroll.run_sent_for_review', "Payroll run for {$run->period_start->toDateString()} to {$run->period_end->toDateString()} sent for review", $run);
    }

    /**
     * Every warning gets a short note, as a payroll administrator would leave.
     */
    private function reviewWarnings(PayrollRun $run, User $reviewer): void
    {
        $previous = $this->issues->previousGross($run);

        foreach ($run->lines()->get() as $line) {
            $reviews = $line->reviewed_issues ?? [];
            foreach ($this->issues->forLine($line, $previous) as $issue) {
                if ($issue['severity'] === 'warning' && $issue['reviewed'] === null) {
                    $reviews[$issue['key']] = ['by' => $reviewer->name, 'by_id' => $reviewer->id, 'at' => now()->toIso8601String(), 'note' => $this->note($issue['message'])];
                }
            }
            $line->forceFill(['reviewed_issues' => $reviews === [] ? null : $reviews])->save();
        }
    }

    private function note(string $message): string
    {
        return match (true) {
            str_contains($message, 'bank account') => 'Paid by cheque this month; bank details requested.',
            str_contains($message, 'Starts during') => 'Prorated start confirmed with HR.',
            str_contains($message, 'Leaves during') => 'Final pay agreed in the exit meeting.',
            str_contains($message, 'Pay changes') => 'Agreed raise from the pay review.',
            str_contains($message, 'unpaid leave') => 'Unpaid leave checked with the leave record.',
            str_contains($message, 'On leave') => 'Statutory pay continues during leave.',
            str_contains($message, 'onboarding') => 'Started work; paid from the start date.',
            default => 'Checked and fine.',
        };
    }

    /**
     * A bank file for each approved run: the older ones marked paid, the latest still to be paid.
     *
     * @param  array{template: string, name: string, settings: array<string, string>}  $format
     * @param  list<PayrollRun>  $runs
     */
    private function bankFiles(SeedContext $context, array $format, array $runs, User $preparer): void
    {
        $bankFormat = BankFormat::query()->firstOrCreate(['name' => $format['name']], [
            'country_code' => $format['country'], 'template' => $format['template'], 'settings' => $format['settings'],
            'is_default' => true, 'is_active' => true, 'created_by' => $preparer->id,
        ]);

        foreach ($runs as $index => $run) {
            $prepared = $this->prepare->prepare($run, $bankFormat);
            if ($prepared['payment_count'] === 0) {
                continue;
            }

            $file = $this->writer->write($bankFormat, $run, $prepared['payments']);
            $paid = $index < count($runs) - 1;
            $export = BankExport::query()->create([
                'payroll_run_id' => $run->id, 'bank_format_id' => $bankFormat->id, 'format_name' => $bankFormat->name, 'template' => $bankFormat->template,
                'file_name' => $file['name'], 'mime' => $file['mime'], 'currency' => $run->currency,
                'payment_count' => $prepared['payment_count'], 'total_cents' => $prepared['total_cents'],
                'excluded' => $prepared['excluded'], 'content' => $file['content'], 'created_by' => $preparer->id,
            ]);
            $export->forceFill([
                'download_count' => 1, 'last_downloaded_at' => $run->approved_at,
                'payment_status' => $paid ? 'paid' : 'not_recorded', 'paid_on' => $paid ? $run->pay_date->toDateString() : null,
                'payment_reference' => $paid ? 'BATCH-'.$run->pay_date->format('Ymd') : null,
                'payment_recorded_by' => $paid ? $preparer->id : null, 'payment_recorded_at' => $paid ? $run->pay_date->copy()->setTime(12, 0) : null,
            ])->save();
        }
    }
}
