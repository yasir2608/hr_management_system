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
    'address_line1', 'address_line2', 'city', 'region', 'postal_code', 'status', 'require_mfa', 'started_with',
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
     * The Short product the company first signed up for. Before the column existed every company started with
     * Short HR, so a missing value means Short HR.
     */
    public function startedWith(): string
    {
        return $this->started_with ?? Products::HR;
    }

    /**
     * The one place that answers "may this company use product X?" as far as billing goes.
     *
     * A company subscribed to the product may use it. A company also keeps the product it started with until its
     * first agreement for that product starts, whatever other products it adds: companies from before products were
     * billed separately, and new companies whose plan operations have not recorded yet. Once such an agreement has
     * started, only a subscription counts, so a company whose agreement ended cannot use the product. Any other
     * product, such as Short HR for a company that started with Ticketing, needs a subscription.
     */
    public function canUse(string $product, ?CarbonImmutable $on = null): bool
    {
        $on ??= CarbonImmutable::today();

        if ($this->subscribesTo($product, $on)) {
            return true;
        }

        return $this->startedWith() === $product && ! $this->hasStartedAgreementFor($product, $on);
    }

    /**
     * The offered products the company may use on the date, in product order.
     *
     * @return list<string>
     */
    public function productsInUse(?CarbonImmutable $on = null): array
    {
        $on ??= CarbonImmutable::today();

        return array_values(array_filter(Products::OFFERED, fn (string $product): bool => $this->canUse($product, $on)));
    }

    /**
     * Where the company stands with a product on the date, as the Products page and the accounts API for other Short
     * apps show it. State: active or trial (an agreement is in force), unbilled (in use while its plan is not recorded
     * yet), upcoming (an agreement starts later) or not_subscribed.
     *
     * @return array{in_use: bool, state: string, current: ?CompanySubscription, upcoming: ?CompanySubscription}
     */
    public function productStatus(string $product, ?CarbonImmutable $on = null): array
    {
        $on ??= CarbonImmutable::today();

        $agreements = $this->subscriptions()->getQuery()->forProduct($product)
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $on->toDateString()))
            ->orderBy('starts_on')->get();
        $current = $agreements->first(fn (CompanySubscription $agreement): bool => ! $agreement->starts_on->gt($on));
        $upcoming = $agreements->first(fn (CompanySubscription $agreement): bool => $agreement->starts_on->gt($on));
        $inUse = $this->canUse($product, $on);

        return [
            'in_use' => $inUse,
            'state' => match (true) {
                $current !== null => $current->status === 'trial' ? 'trial' : 'active',
                $inUse => 'unbilled',
                $upcoming !== null => 'upcoming',
                default => 'not_subscribed',
            },
            'current' => $current,
            'upcoming' => $upcoming,
        ];
    }

    /**
     * Whether an agreement for the product had started by the date.
     */
    public function hasStartedAgreementFor(string $product, ?CarbonImmutable $on = null): bool
    {
        return $this->subscriptions()->getQuery()->forProduct($product)
            ->where('starts_on', '<=', ($on ?? CarbonImmutable::today())->toDateString())->exists();
    }
}
