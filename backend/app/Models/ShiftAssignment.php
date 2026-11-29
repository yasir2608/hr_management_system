<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who works which shift (or rotation) from start_date to end_date (NULL = until changed).
 * For a day several cover, the one starting latest wins, then the newest.
 */
#[Fillable(['employee_id', 'work_shift_id', 'shift_rotation_id', 'rotation_start_date', 'start_date', 'end_date', 'source', 'shift_change_request_id', 'created_by'])]
class ShiftAssignment extends Model
{
    use BelongsToCompany, HasUlids;

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_REQUEST = 'request';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'rotation_start_date' => 'date:Y-m-d'];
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
     * @return BelongsTo<ShiftRotation, $this>
     */
    public function rotation(): BelongsTo
    {
        return $this->belongsTo(ShiftRotation::class, 'shift_rotation_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function covers(string $date): bool
    {
        return $date >= $this->start_date->toDateString() && ($this->end_date === null || $date <= $this->end_date->toDateString());
    }
}
