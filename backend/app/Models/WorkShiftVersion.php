<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A shift's times and rules from a date (effective_from NULL = since always).
 */
#[Fillable(['work_shift_id', 'effective_from', 'start_time', 'end_time', 'break_minutes', 'late_grace_minutes', 'early_leave_grace_minutes', 'follows_daylight_saving', 'created_by'])]
class WorkShiftVersion extends Model
{
    use BelongsToCompany, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effective_from' => 'date:Y-m-d', 'break_minutes' => 'integer', 'late_grace_minutes' => 'integer',
            'early_leave_grace_minutes' => 'integer', 'follows_daylight_saving' => 'boolean',
        ];
    }

    public function start(): string
    {
        return substr((string) $this->start_time, 0, 5);
    }

    public function end(): string
    {
        return substr((string) $this->end_time, 0, 5);
    }

    /**
     * Minutes from start to end (past midnight when the end is not after the start).
     */
    public function lengthMinutes(): int
    {
        [$startHour, $startMinute] = array_map('intval', explode(':', $this->start()));
        [$endHour, $endMinute] = array_map('intval', explode(':', $this->end()));
        $length = ($endHour * 60 + $endMinute) - ($startHour * 60 + $startMinute);

        return $length <= 0 ? $length + 1440 : $length;
    }

    /**
     * @return array{start: string, end: string, break_minutes: int, working_minutes: int, late_grace_minutes: int, early_leave_grace_minutes: int, follows_daylight_saving: bool, effective_from: ?string}
     */
    public function rules(): array
    {
        return [
            'start' => $this->start(),
            'end' => $this->end(),
            'break_minutes' => (int) $this->break_minutes,
            'working_minutes' => max(0, $this->lengthMinutes() - (int) $this->break_minutes),
            'late_grace_minutes' => (int) $this->late_grace_minutes,
            'early_leave_grace_minutes' => (int) $this->early_leave_grace_minutes,
            'follows_daylight_saving' => (bool) $this->follows_daylight_saving,
            'effective_from' => $this->effective_from?->toDateString(),
        ];
    }
}
