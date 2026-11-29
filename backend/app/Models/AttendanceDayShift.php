<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * The shift a finished day was judged against (NULL = no shift), so later edits never change history.
 * Cleared when HR deliberately re-plans past days (an assignment that starts in the past).
 */
#[Fillable(['employee_id', 'work_date', 'shift'])]
class AttendanceDayShift extends Model
{
    use BelongsToCompany, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['work_date' => 'date:Y-m-d', 'shift' => 'array'];
    }
}
