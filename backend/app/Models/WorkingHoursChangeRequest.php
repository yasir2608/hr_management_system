<?php

namespace App\Models;

use App\Approvals\Approvable;
use App\Approvals\TracksApprovalStatus;
use App\Employees\EmployeeRecord;
use App\Models\Concerns\BelongsToCompany;
use App\Support\Activity;
use App\Support\Notifier;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request to change an employee's daily working hours from a date. Once approved it is written
 * as a job change, so job history keeps the previous hours.
 */
#[Fillable(['employee_id', 'current_hours', 'requested_hours', 'effective_from', 'applied_from', 'reason', 'status', 'approval_request_id', 'requested_by', 'decided_at'])]
class WorkingHoursChangeRequest extends Model implements Approvable, TracksApprovalStatus
{
    use BelongsToCompany, HasUlids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_INFO_REQUESTED = 'info_requested';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_CANCELLED = 'cancelled';

    public const OPEN_STATUSES = [self::STATUS_PENDING, self::STATUS_INFO_REQUESTED];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['current_hours' => 'decimal:2', 'requested_hours' => 'decimal:2', 'effective_from' => 'date:Y-m-d', 'applied_from' => 'date:Y-m-d', 'decided_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<ApprovalRequest, $this>
     */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(ApprovalRequest::class, 'approval_request_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function onApprovalStatusChanged(ApprovalRequest $request): void
    {
        $this->forceFill(['status' => $request->status === ApprovalRequest::STATUS_INFO_REQUESTED ? self::STATUS_INFO_REQUESTED : self::STATUS_PENDING])->save();
    }

    public function onApprovalDecided(ApprovalRequest $request): void
    {
        $this->forceFill([
            'status' => match ($request->status) {
                ApprovalRequest::STATUS_APPROVED => self::STATUS_APPROVED,
                ApprovalRequest::STATUS_DECLINED => self::STATUS_DECLINED,
                default => self::STATUS_CANCELLED,
            },
            'decided_at' => now(),
        ])->save();

        if ($this->status === self::STATUS_APPROVED) {
            $this->apply();
        }

        Activity::record("employee.working_hours_change_{$this->status}", "Working hours change for {$this->employee->fullName()} {$this->status}", $this);
    }

    /**
     * Writes the new hours as a job change from the requested date; the rest of the job stays as it is.
     * Approved after that date, it starts on the day of approval instead (never backdated), and the
     * requester is told.
     */
    public function apply(): void
    {
        $employee = $this->employee;
        $today = now()->toDateString();
        $from = max($this->effective_from->toDateString(), $today);
        $this->forceFill(['applied_from' => $from])->save();

        if ($from !== $this->effective_from->toDateString()) {
            Notifier::send([$this->requested_by], 'approval.approved', "Working hours change applies from {$from}", [
                'body' => "It was approved after the requested start date ({$this->effective_from->toDateString()}), so it applies from the day of approval.",
                'link' => '/attendance?tab=myshifts', 'subject' => $this,
            ]);
        }

        app(EmployeeRecord::class)->changeJob($employee, [
            'job_title' => (string) $employee->current_job_title,
            'department_id' => $employee->current_department_id,
            'team_id' => $employee->current_team_id,
            'employment_type' => $employee->current_employment_type,
            'working_hours_per_day' => (float) $this->requested_hours,
        ], $from, 'Working hours change request: '.$this->reason, $this->requester);
    }
}
