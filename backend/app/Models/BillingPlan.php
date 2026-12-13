<?php

namespace App\Models;

use App\Support\Products;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A plan Short Teams offers to customers for one product (see Products). Platform-wide: not tied to a company.
 */
#[Fillable(['product', 'name', 'description', 'price_basis', 'price', 'currency', 'billing_period', 'is_active'])]
class BillingPlan extends Model
{
    use HasUlids;

    public const BASES = ['flat', 'per_employee'];

    public const PERIODS = ['monthly', 'quarterly', 'annual'];

    protected $attributes = ['product' => Products::HR];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'is_active' => 'boolean'];
    }

    /**
     * @return HasMany<CompanySubscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(CompanySubscription::class);
    }
}
