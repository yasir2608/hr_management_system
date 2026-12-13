<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person's access to a Short product other than Short HR, in one company. Rows are never deleted: removing access
 * sets revoked_at, so the history is kept. Like CompanyUser, queries filter by company explicitly.
 */
#[Fillable(['company_id', 'company_user_id', 'product', 'granted_by', 'revoked_at', 'revoked_by'])]
class ProductAccess extends Model
{
    use HasUlids;

    protected $table = 'product_access';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['revoked_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<CompanyUser, $this>
     */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(CompanyUser::class, 'company_user_id');
    }

    /**
     * Access that has not been removed.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('revoked_at');
    }
}
