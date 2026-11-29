<?php

namespace App\Models;

use App\Approvals\Approvable;
use App\Approvals\TracksApprovalStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Support\Activity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A request to work another shift for some days. Once approved it becomes a shift assignment.
 */
#[Fillable(['employee_id', 'work_shift_id', 'start_date', 'end_date', 'reason', 'status', 'approval_request_id', 'requested_by', 'decided_at', 'withdrawn_at', 'withdrawn_by'])]
class ShiftChangeRequest extends Model implements Approvable, TracksApprovalStatus
{
    use BelongsToCompany, HasUlids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_INFO_REQUESTED = 'info_requested';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_CANCELLED = 'cancelled';

    /** Approved, then taken back for the days that had not started. */
    public const STATUS_WITHDRAWN = 'withdrawn';

    public const OPEN_STATUSES = [self::STATUS_PENDING, self::STATUS_INFO_REQUESTED];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'decided_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<WorkShift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(WorkShift::class, 'work_shift_id');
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

        Activity::record("attendance.shift_change_{$this->status}", "Shift change for {$this->employee->fullName()} {$this->status}", $this);
    }

    /**
     * @return HasOne<ShiftAssignment, $this>
     */
    public function assignment(): HasOne
    {
        return $this->hasOne(ShiftAssignment::class);
    }

    /**
     * Takes an approved change back for the days that have not started (today counts as started).
     */
    public function withdraw(User $by): void
    {
        $today = now()->toDateString();
        $assignment = $this->assignment;

        if ($assignment !== null) {
            if ($assignment->start_date->toDateString() > $today) {
                $assignment->delete();
            } else {
                $assignment->forceFill(['end_date' => $today])->save();
            }
        }

        $this->forceFill(['status' => self::STATUS_WITHDRAWN, 'withdrawn_at' => now(), 'withdrawn_by' => $by->id])->save();
        Activity::record('attendance.shift_change_withdrawn', "Shift change for {$this->employee->fullName()} withdrawn", $this);
    }

    /**
     * Puts the approved shift on the requested days.
     */
    public function apply(): ShiftAssignment
    {
        return ShiftAssignment::query()->create([
            'employee_id' => $this->employee_id,
            'work_shift_id' => $this->work_shift_id,
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date->toDateString(),
            'source' => ShiftAssignment::SOURCE_REQUEST,
            'shift_change_request_id' => $this->id,
            'created_by' => $this->requested_by,
        ]);
    }
}
