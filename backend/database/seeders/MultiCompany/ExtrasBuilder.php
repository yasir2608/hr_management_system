<?php

namespace Database\Seeders\MultiCompany;

use App\Access\InviteUser;
use App\Models\BillingInvoice;
use App\Models\BillingPlan;
use App\Models\CompanySubscription;
use App\Models\Employee;
use App\Models\EmployeeUpdateRequest;
use App\Models\Invitation;
use App\Models\OnboardingTask;
use App\Models\Role;
use App\Models\UserNotification;
use App\Onboarding\StartOnboarding;
use Illuminate\Support\Carbon;

/**
 * The rest of a lived-in workspace: onboarding checklists for new starters, profile change
 * requests, invitations, read and unread notifications, and the M.Y HRMS subscription with
 * its invoices.
 */
final class ExtrasBuilder
{
    /** [name, description, basis, price, currency, period] */
    public const PLANS = [
        ['Starter', 'Up to 15 employees, core HR, leave and attendance.', 'flat', 49, 'USD', 'monthly'],
        ['Growth', 'Payroll for one country, approvals and reports.', 'per_employee', 6, 'USD', 'monthly'],
        ['Scale', 'Several payroll countries, custom roles and priority support.', 'per_employee', 60, 'USD', 'annual'],
    ];

    public function __construct(private readonly StartOnboarding $onboarding, private readonly InviteUser $invite) {}

    public function build(SeedContext $context): void
    {
        $this->onboardingChecklists($context);
        $this->updateRequests($context);
        $this->invitations($context);
        $this->notifications($context);
        $this->subscription($context);
    }

    /**
     * New starters (still onboarding, or joined in the last three months) get the default
     * checklist; tasks already due are done, the rest are still open, and one is blocked.
     */
    private function onboardingChecklists(SeedContext $context): void
    {
        $hr = $context->hr();

        SeedContext::actingAs($hr, function () use ($context, $hr): void {
            foreach ($context->employees as $employee) {
                $recent = $employee->start_date->greaterThan(now()->subDays(90));
                if ($employee->current_status === Employee::STATUS_ENDED || (! $recent && $employee->current_status !== Employee::STATUS_ONBOARDING)) {
                    continue;
                }

                $this->onboarding->handle($employee);
                $stillOnboarding = $employee->current_status === Employee::STATUS_ONBOARDING;

                foreach (OnboardingTask::query()->where('employee_id', $employee->id)->orderBy('position')->get() as $task) {
                    $due = $task->due_date->toDateString() < now()->toDateString();
                    $done = ! $stillOnboarding || ($due && ! ($task->owner_type === 'employee' && $task->employee_field_group === 'tax'));

                    if ($stillOnboarding && $task->owner_type === 'it') {
                        $task->forceFill(['status' => OnboardingTask::STATUS_BLOCKED, 'blocked_reason' => 'Laptop on back order; the supplier says next week.'])->save();
                    } elseif ($done) {
                        $task->forceFill([
                            'status' => OnboardingTask::STATUS_DONE,
                            'completed_at' => Carbon::parse(min($task->due_date->toDateString(), now()->toDateString()))->setTime(14, 0),
                            'completed_by' => $task->owner_user_id ?? $hr->id,
                        ])->save();
                    }
                }
            }
        });
    }

    /**
     * A row: [employee number, {field: new value}, note, status, review note].
     */
    private function updateRequests(SeedContext $context): void
    {
        foreach ($context->spec['update_requests'] ?? [] as [$number, $changes, $note, $status, $reviewNote]) {
            $employee = $context->employee($number);
            $reviewed = $status !== EmployeeUpdateRequest::STATUS_PENDING && $status !== EmployeeUpdateRequest::STATUS_WITHDRAWN;

            EmployeeUpdateRequest::query()->create([
                'employee_id' => $employee->id,
                'requested_by' => $context->userOf($number)->id,
                'changes' => collect($changes)->map(fn ($new, string $field): array => ['old' => $employee->getAttribute($field), 'new' => $new])->all(),
                'note' => $note,
                'status' => $status,
                'reviewed_by' => $reviewed ? $context->hr()->id : null,
                'reviewed_at' => $reviewed ? now()->subDays(4) : null,
                'review_note' => $reviewNote,
            ]);

            if ($status === EmployeeUpdateRequest::STATUS_APPROVED) {
                $employee->forceFill($changes)->save();
            }
        }
    }

    /**
     * A row: [email, role key, employee number or null, status (pending | expired | revoked)].
     */
    private function invitations(SeedContext $context): void
    {
        $owner = $context->owner();

        SeedContext::actingAs($owner, function () use ($context, $owner): void {
            foreach ($context->spec['invitations'] ?? [] as [$email, $roleKey, $number, $status]) {
                $invitation = $this->invite->invite([
                    'email' => $email,
                    'role_id' => Role::query()->where('key', $roleKey)->value('id'),
                    'employee_id' => $number === null ? null : $context->employee($number)->id,
                ], $owner);

                if ($status === Invitation::STATUS_EXPIRED) {
                    $invitation->forceFill(['status' => Invitation::STATUS_EXPIRED, 'expires_at' => now()->subDays(5), 'last_sent_at' => now()->subDays(12), 'created_at' => now()->subDays(12)])->save();
                } elseif ($status === Invitation::STATUS_REVOKED) {
                    $invitation->forceFill(['status' => Invitation::STATUS_REVOKED])->save();
                }
            }
        });
    }

    /**
     * People have read most notifications that did not ask them to act.
     */
    private function notifications(SeedContext $context): void
    {
        UserNotification::query()->where('action_required', false)->get()
            ->filter(fn (UserNotification $notification): bool => SeedContext::pick($notification->id, 3) !== 0)
            ->each(fn (UserNotification $notification) => $notification->forceFill(['read_at' => now()->subHours(2 + SeedContext::pick($notification->id.'r', 40))])->save());
    }

    private function subscription(SeedContext $context): void
    {
        $spec = $context->spec['subscription'] ?? null;
        if ($spec === null) {
            return;
        }

        foreach (self::PLANS as [$name, $description, $basis, $price, $currency, $period]) {
            BillingPlan::query()->firstOrCreate(['name' => $name], ['description' => $description, 'price_basis' => $basis, 'price' => $price, 'currency' => $currency, 'billing_period' => $period, 'is_active' => true]);
        }

        $plan = BillingPlan::query()->where('name', $spec['plan'])->firstOrFail();
        $starts = Carbon::parse(SeedContext::date($spec['starts']))->startOfMonth();
        $subscription = CompanySubscription::query()->create([
            'company_id' => $context->company->id, 'billing_plan_id' => $plan->id, 'plan_name' => $plan->name, 'price_basis' => $plan->price_basis,
            'price' => $spec['price'] ?? $plan->price, 'currency' => $plan->currency, 'billing_period' => $plan->billing_period,
            'employee_limit' => $spec['limit'] ?? null, 'starts_on' => $starts->toDateString(), 'status' => $spec['status'], 'notes' => $spec['notes'] ?? null,
        ]);

        if ($spec['status'] === 'trial') {
            return;
        }

        $months = $plan->billing_period === 'annual' ? 12 : 1;
        $count = $context->company->id === null ? 0 : Employee::query()->where('current_status', '!=', Employee::STATUS_ENDED)->count();
        $amount = $plan->price_basis === 'per_employee' ? round((float) $subscription->price * $count, 2) : (float) $subscription->price;
        $slug = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $context->company->name), 0, 6));
        $periodStart = Carbon::parse(max($starts->toDateString(), now()->subMonths($months * 3)->startOfMonth()->toDateString()))->startOfMonth();

        for ($i = 0; $periodStart->lessThanOrEqualTo(now()) && $i < 4; $i++, $periodStart->addMonths($months)) {
            $issued = $periodStart->copy();
            $isLatest = $periodStart->copy()->addMonths($months)->greaterThan(now());
            $overdue = ($spec['overdue'] ?? false) && $isLatest;

            BillingInvoice::query()->create([
                'company_id' => $context->company->id, 'company_subscription_id' => $subscription->id,
                'reference' => "MYH-{$slug}-".$periodStart->format('Ym'),
                'period_start' => $periodStart->toDateString(), 'period_end' => $periodStart->copy()->addMonths($months)->subDay()->toDateString(),
                'amount' => $amount, 'currency' => $subscription->currency, 'issued_on' => $issued->toDateString(),
                'due_on' => $issued->copy()->addDays($overdue ? 10 : 14)->toDateString(), 'status' => 'issued',
                'paid_on' => $isLatest ? null : $issued->copy()->addDays(6)->toDateString(),
                'payment_method' => $isLatest ? null : 'bank_transfer',
                'payment_reference' => $isLatest ? null : 'TRF-'.$issued->format('ymd').'-'.substr($slug, 0, 3),
                'payment_recorded_at' => $isLatest ? null : $issued->copy()->addDays(7),
            ]);
        }
    }
}
