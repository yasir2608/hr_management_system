<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company's request to add or drop a Short product, handled by Short Teams operations. Read by both the company
 * and the staff console, so it does not use the company scope; queries filter by company explicitly.
 */
#[Fillable(['company_id', 'product', 'action', 'note', 'status', 'requested_by', 'handled_by', 'handled_at', 'handled_note'])]
class ProductRequest extends Model
{
    use HasUlids;

    public const ADD = 'add';

    public const DROP = 'drop';

    public const OPEN = 'open';

    public const HANDLED = 'handled';

    public const WITHDRAWN = 'withdrawn';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where('status', self::OPEN);
    }

    /**
     * What the company or staff see about the request.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'product' => $this->product,
            'action' => $this->action,
            'note' => $this->note,
            'status' => $this->status,
            'requested_by' => $this->requester?->name,
            'requested_at' => $this->created_at?->toIso8601String(),
            'handled_by' => $this->handler?->name,
            'handled_at' => $this->handled_at?->toIso8601String(),
            'handled_note' => $this->handled_note,
        ];
    }
}
