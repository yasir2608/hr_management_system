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
     * Whether the company itself is suspended is a separate check (isActive).
     */
    public function subscribesTo(string $product, ?CarbonImmutable $on = null): bool
    {
        if (! array_key_exists($product, Products::ALL)) {
            throw new InvalidArgumentException("Unknown product [{$product}].");
        }

        return CompanySubscription::inForce($this->subscriptions()->getQuery()->forProduct($product), $on ?? CarbonImmutable::today())->exists();
    }

    /**
     * The one place that answers "may this company use product X?" as far as billing goes.
     *
     * A company subscribed to the product may use it. Short HR is also open to a company that has never had any
     * agreement in force: companies from before products were billed separately, and new companies whose plan
     * operations have not recorded yet. Once any agreement has started, only a subscription to the product counts,
     * so a company whose Short HR agreement ended, or one that only takes Ticketing, cannot use Short HR.
     */
    public function canUse(string $product, ?CarbonImmutable $on = null): bool
    {
        $on ??= CarbonImmutable::today();

        if ($this->subscribesTo($product, $on)) {
            return true;
        }

        return $product === Products::HR && ! $this->hasStartedAnyAgreement($on);
    }

    /**
     * Whether any agreement, for any product, had started by the date.
     */
    public function hasStartedAnyAgreement(?CarbonImmutable $on = null): bool
    {
        return $this->subscriptions()->where('starts_on', '<=', ($on ?? CarbonImmutable::today())->toDateString())->exists();
    }
}
