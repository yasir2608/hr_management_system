<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['leave_year_start_month', 'half_day_leave_allowed', 'insufficient_balance_rule', 'attendance_enabled', 'attendance_started_on', 'attendance_restriction', 'attendance_allowed_networks', 'attendance_restriction_message', 'standard_hours_per_day', 'shift_start_time', 'shift_end_time', 'late_grace_minutes', 'allow_multiple_clock_ins', 'skipped_at', 'confirmed_at'])]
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
            'late_grace_minutes' => 'integer',
            'allow_multiple_clock_ins' => 'boolean',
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
            'late_grace_minutes' => 0,
            'allow_multiple_clock_ins' => false,
        ]);
    }

    /**
     * The company's work shift as local "H:i" times, or null when no shift is set.
     *
     * @return array{start: string, end: string, late_grace_minutes: int}|null
     */
    public function shift(): ?array
    {
        if (! $this->shift_start_time || ! $this->shift_end_time) {
            return null;
        }

        return [
            'start' => substr((string) $this->shift_start_time, 0, 5),
            'end' => substr((string) $this->shift_end_time, 0, 5),
            'late_grace_minutes' => (int) $this->late_grace_minutes,
        ];
    }
}
