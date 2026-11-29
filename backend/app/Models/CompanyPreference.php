<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['leave_year_start_month', 'half_day_leave_allowed', 'insufficient_balance_rule', 'attendance_enabled', 'attendance_started_on', 'attendance_restriction', 'attendance_allowed_networks', 'attendance_restriction_message', 'standard_hours_per_day', 'allow_multiple_clock_ins', 'shift_change_approval', 'working_hours_change_approval', 'skipped_at', 'confirmed_at'])]
class CompanyPreference extends Model
{
    use BelongsToCompany, HasUlids;

    public const BALANCE_BLOCK = 'block';

    public const BALANCE_ALLOW_UNPAID = 'allow_unpaid';

    public const BALANCE_EXCEPTION = 'exception';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'leave_year_start_month' => 'integer',
            'half_day_leave_allowed' => 'boolean',
            'attendance_enabled' => 'boolean',
            'attendance_started_on' => 'date:Y-m-d',
            'attendance_allowed_networks' => 'array',
            'standard_hours_per_day' => 'decimal:2',
            'allow_multiple_clock_ins' => 'boolean',
            'shift_change_approval' => 'array',
            'working_hours_change_approval' => 'array',
            'skipped_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    /**
     * Absences are counted from the day attendance is switched on (again), never before.
     */
    protected static function booted(): void
    {
        static::saving(function (self $preferences): void {
            if ($preferences->attendance_enabled && $preferences->isDirty('attendance_enabled') && ! $preferences->isDirty('attendance_started_on')) {
                $preferences->attendance_started_on = now()->toDateString();
            }
        });
    }

    /**
     * The company's preferences, or unsaved defaults when none were set.
     */
    public static function current(): self
    {
        return self::query()->first() ?? new self([
            'leave_year_start_month' => 1,
            'half_day_leave_allowed' => true,
            'insufficient_balance_rule' => self::BALANCE_BLOCK,
            'attendance_enabled' => false,
            'standard_hours_per_day' => 8,
            'allow_multiple_clock_ins' => false,
        ]);
    }

    /**
     * The approval chain for shift-change requests: "manager", "second_manager", "role:<role key>"
     * or "user:<user id>" steps in order. An empty list means changes need no approval.
     * Companies that never chose one ask the employee's manager.
     *
     * @return list<string>
     */
    public function shiftChangeApproval(): array
    {
        return $this->shift_change_approval ?? ['manager'];
    }

    /**
     * The approval chain for working-hours change requests, in the same form. Unset = manager, then HR.
     *
     * @return list<string>
     */
    public function workingHoursChangeApproval(): array
    {
        return $this->working_hours_change_approval ?? ['manager', 'role:hr_admin'];
    }
}
