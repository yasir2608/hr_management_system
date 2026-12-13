<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's membership of a company. Rows are never deleted; removal sets status = removed.
 */
#[Fillable(['company_id', 'user_id', 'status', 'joined_at', 'suspended_at', 'removed_at'])]
class CompanyUser extends Model
{
    use HasUlids;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_REMOVED = 'removed';

    protected $table = 'company_users';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
            'suspended_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Whether the person may use another Short app (a product given per person) for this company now: an active
     * membership of an active company that has the product, and access given.
     */
    public function mayUse(string $product): bool
    {
        return $this->isActive() && $this->company->isActive() && $this->company->canUse($product)
            && ProductAccess::query()->active()->where('company_user_id', $this->id)->where('product', $product)->exists();
    }
}
