<?php

namespace App\Models;

use App\Support\Products;
use Carbon\CarbonImmutable;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

#[Fillable([
    'name', 'legal_name', 'country_code', 'contact_email', 'phone',
    'address_line1', 'address_line2', 'city', 'region', 'postal_code', 'status', 'require_mfa',
])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory, HasUlids;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['suspended_at' => 'datetime', 'require_mfa' => 'boolean'];
    }

    /**
     * @return HasMany<CompanyUser, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyUser::class);
    }

    /**
     * @return HasMany<CompanySubscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(CompanySubscription::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Whether the company has a trial or active agreement for the product in force on the date (today by default).
     * The one place that answers "may this company use product X?" as far as billing goes; whether the company
     * itself is suspended is a separate check (isActive).
     */
    public function subscribesTo(string $product, ?CarbonImmutable $on = null): bool
    {
        if (! array_key_exists($product, Products::ALL)) {
            throw new InvalidArgumentException("Unknown product [{$product}].");
        }

        return CompanySubscription::inForce($this->subscriptions()->getQuery()->forProduct($product), $on ?? CarbonImmutable::today())->exists();
    }
}
