<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A rotation's pattern from a date (effective_from NULL = since always).
 * pattern = [{"work_shift_id": "..." or null for days off, "days": 7}, ...]
 */
#[Fillable(['shift_rotation_id', 'effective_from', 'pattern', 'created_by'])]
class ShiftRotationVersion extends Model
{
    use BelongsToCompany, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['effective_from' => 'date:Y-m-d', 'pattern' => 'array'];
    }
}
