<?php

namespace Database\Seeders\MultiCompany;

use App\Leave\BalanceCalculator;
use App\Leave\PolicyResolver;
use App\Leave\SubmitLeaveRequest;
use App\Models\CompanyHoliday;
use App\Models\Employee;
use App\Models\LeaveBalanceAdjustment;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Holidays, leave types, policies (with versions), balance adjustments and leave requests.
 * Requests go through SubmitLeaveRequest, so day counts skip weekends and holidays and every
 * request respects the balance rule, then ApprovalOutcomes settles them.
 *
 * A request row: [employee number, type code, days from today, working days, outcome, reason, extra].
 * The start is moved to the next working day; extra may hold half => start|end|single, by => hr, comment.
 */
final class LeaveBuilder
{
    public function __construct(
        private readonly SubmitLeaveRequest $submit,
        private readonly ApprovalOutcomes $outcomes,
        private readonly BalanceCalculator $balances,
        private readonly PolicyResolver $policies,
    ) {}

    public function build(SeedContext $context): void
    {
        foreach ($context->spec['holidays'] ?? [] as [$date, $name, $locationCode]) {
            CompanyHoliday::query()->create(['date' => $date, 'name' => $name, 'location_id' => $locationCode === null ? null : $context->locations[$locationCode]->id]);
        }

        $leave = $context->spec['leave'];
        $skip = $leave['skip'] ?? [];

        // A company's own type with a starter's code replaces that starter.
        $types = collect([...LeaveType::STARTERS, ...($leave['types'] ?? [])])->keyBy(1)->values();

        foreach ($types as $type) {
            [$name, $code, $color, $paid, $balance, $approval, $reason, $attachment] = $type;
            if (in_array($code, $skip, true)) {
                continue;
            }
            $context->leaveTypes[$code] = LeaveType::query()->create([
                'name' => $name, 'code' => $code, 'color' => $color, 'is_paid' => $paid, 'uses_balance' => $balance, 'approval' => $approval,
                'reason_required' => $reason, 'attachment_after_days' => $attachment, 'requestable_by' => $type[8] ?? 'all',
                'is_active' => ! in_array($code, $leave['inactive'] ?? [], true),
            ]);
        }

        $this->policies($context, $leave['policies']);
        $this->adjustments($context, $leave['adjustments'] ?? []);

        $this->requests($context, $leave['requests'] ?? []);
    }

    /**
     * Leave requests only, for a company whose leave types and policies already exist ($context->leaveTypes filled).
     *
     * @param  list<array<int, mixed>>  $rows
     */
    public function requests(SeedContext $context, array $rows): void
    {
        foreach ($rows as $row) {
            $this->request($context, $row);
        }
    }

    /**
     * @param  list<array<int|string, mixed>>  $policies
     */
    private function policies(SeedContext $context, array $policies): void
    {
        $series = [];
        $defaultFrom = $this->balances->leaveYear()['start']->copy()->subYear()->toDateString();

        foreach ($policies as $policy) {
            [$code, $name, $days, $accrual, $carry] = $policy;
            $appliesTo = $policy['applies_to'] ?? null;
            $seriesKey = $policy['series'] ?? $name;

            LeavePolicy::query()->create([
                'leave_type_id' => $context->leaveTypes[$code]->id,
                'series_id' => $series[$seriesKey] ??= (string) Str::ulid(),
                'name' => $name,
                'effective_from' => SeedContext::date($policy['from'] ?? $defaultFrom),
                'effective_to' => isset($policy['to']) ? SeedContext::date($policy['to']) : null,
                'annual_days' => $days,
                'accrual' => $accrual,
                'carry_over_days' => $carry,
                'applies_to' => $appliesTo === null ? null : array_filter([
                    'work_countries' => $appliesTo['countries'] ?? [],
                    'employment_types' => $appliesTo['types'] ?? [],
                    'location_ids' => array_map(fn (string $code): string => $context->locations[$code]->id, $appliesTo['locations'] ?? []),
                    'department_ids' => array_map(fn (string $name): string => $context->departments[$name]->id, $appliesTo['departments'] ?? []),
                ]),
            ]);
        }
    }

    /**
     * @param  list<array{0: string, 1: string, 2: float, 3: string, 4: string}>  $adjustments
     */
    private function adjustments(SeedContext $context, array $adjustments): void
    {
        $yearStart = $this->balances->leaveYear()['start']->toDateString();

        foreach ($adjustments as [$number, $code, $days, $kind, $reason]) {
            LeaveBalanceAdjustment::query()->create([
                'employee_id' => $context->employee($number)->id, 'leave_type_id' => $context->leaveTypes[$code]->id,
                'leave_year_start' => $yearStart, 'days' => $days, 'kind' => $kind, 'reason' => $reason, 'created_by' => $context->hr()->id,
            ]);
        }
    }

    /**
     * @param  array<int, mixed>  $row
     */
    private function request(SeedContext $context, array $row): void
    {
        [$number, $code, $offset, $days, $outcome, $reason] = $row;
        $extra = $row[6] ?? [];
        $employee = $context->employee($number);
        $type = $context->leaveTypes[$code];
        $start = $context->workingDay($offset, $employee->current_location_id);
        $end = $context->addWorkingDays($start, $days, $employee->current_location_id);
        $half = $extra['half'] ?? null;

        $requester = ($extra['by'] ?? null) === 'hr' || $type->requestable_by === 'hr_only' || $context->userOf($number) === null
            ? $context->hr()
            : $context->userOf($number);

        $this->carryOverIfNeeded($context, $employee, $type, $start, (float) $days);

        $request = SeedContext::actingAs($requester, fn (): LeaveRequest => $this->submit->handle($employee, [
            'leave_type_id' => $type->id,
            'start_date' => $start,
            'end_date' => $end,
            'start_half' => in_array($half, ['start', 'single'], true),
            'end_half' => $half === 'end',
            'reason' => $reason,
        ], $requester));

        // Requests made weeks ago carry their own dates, so lists and inboxes read naturally.
        $submitted = Carbon::parse(min($start, now()->toDateString()))->subDays(7 + SeedContext::pick($request->id, 14))->setTime(10, 15);
        $request->forceFill(['created_at' => $submitted])->saveQuietly();
        $request->approval?->forceFill(['created_at' => $submitted])->saveQuietly();

        if ($request->approval !== null) {
            $this->outcomes->settle($context, $request->approval, $outcome, $extra['comment'] ?? null);
        }
    }

    /**
     * Records the year-end carry-over HR would already have made when a request falls early in a leave year whose
     * balance has barely built up (monthly accrual), so seeding works on any date, including late December and early
     * January. Only when the balance would otherwise be short, and once per employee, type and leave year: unused days
     * from the previous leave year, capped at the policy's carry-over limit.
     */
    private function carryOverIfNeeded(SeedContext $context, Employee $employee, LeaveType $type, string $start, float $days): void
    {
        if (! $type->uses_balance || $this->balances->balance($employee, $type, $start)['available'] >= $days) {
            return;
        }

        $yearStart = $this->balances->leaveYear($start)['start'];
        $exists = LeaveBalanceAdjustment::query()->where('employee_id', $employee->id)->where('leave_type_id', $type->id)
            ->whereDate('leave_year_start', $yearStart->toDateString())->where('kind', 'carry_over')->exists();
        $previousYearEnd = $yearStart->copy()->subDay()->toDateString();
        $limit = (float) ($this->policies->for($employee, $type, $previousYearEnd)?->carry_over_days ?? 0);

        if ($exists || $limit <= 0 || $employee->start_date->toDateString() > $previousYearEnd) {
            return;
        }

        $unused = max(0.0, $this->balances->balance($employee, $type, $previousYearEnd)['available']);
        $carried = min($unused, $limit);
        if ($carried <= 0) {
            return;
        }

        LeaveBalanceAdjustment::query()->create([
            'employee_id' => $employee->id, 'leave_type_id' => $type->id, 'leave_year_start' => $yearStart->toDateString(),
            'days' => $carried, 'kind' => 'carry_over', 'reason' => 'Carried over from '.$yearStart->copy()->subYear()->year, 'created_by' => $context->hr()->id,
        ]);
    }
}
