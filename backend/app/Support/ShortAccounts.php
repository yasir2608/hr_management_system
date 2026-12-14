<?php

namespace App\Support;

use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\CompanySubscription;
use App\Models\CompanyUser;
use App\Models\ProductAccess;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * What another Short app (Short Ticketing, later Short Messaging) may see of the accounts Short HR keeps for the whole
 * suite: the companies that have its product, and the people in them who were given access to it. Nothing else of
 * Short HR (employees, payroll, prices) is shared. Used by the accounts API.
 */
class ShortAccounts
{
    /** Products that are separate Short apps and can be registered for "Sign in with Short". */
    public const APP_PRODUCTS = [Products::TICKETS, Products::MESSAGES];

    public function __construct(private readonly CurrentCompany $currentCompany) {}

    /**
     * The companies an app may read: those that started with its product or have ever had an agreement for it. A
     * company whose agreement has ended stays readable, so the app can see it is no longer in use.
     *
     * @return Builder<Company>
     */
    public static function customersOf(string $product): Builder
    {
        return Company::query()->where(fn (Builder $query) => $query
            ->where('started_with', $product)
            ->orWhereHas('subscriptions', fn (Builder $agreements) => $agreements->where('product', $product)));
    }

    public static function isCustomer(Company $company, string $product): bool
    {
        return self::customersOf($product)->whereKey($company->getKey())->exists();
    }

    /**
     * @return array<string, mixed>
     */
    public function company(Company $company, string $product, ?CarbonImmutable $on = null): array
    {
        $on ??= CarbonImmutable::today();
        $status = $company->productStatus($product, $on);
        $timezone = $this->currentCompany->runAs($company, fn (): ?string => CompanySetting::query()->value('timezone'));

        return [
            'id' => $company->id,
            'name' => $company->name,
            'legal_name' => $company->legal_name,
            'country_code' => $company->country_code,
            'timezone' => $timezone,
            // active | suspended (by Short Teams). A suspended company may not use any Short product.
            'status' => $company->status,
            // Every Short product the company can use now, so an app's product switcher offers only those.
            'products' => $company->isActive() ? $company->productsInUse($on) : [],
            'subscription' => [
                'product' => $product,
                'in_use' => $status['in_use'] && $company->isActive(),
                'state' => $status['state'],
                'current' => $status['current'] ? self::agreement($status['current'], $on) : null,
                'upcoming' => $status['upcoming'] ? self::agreement($status['upcoming'], $on) : null,
            ],
        ];
    }

    /**
     * People in the company who were given access to the product and are still members (active or suspended).
     *
     * @return Builder<CompanyUser>
     */
    public static function peopleWithAccess(Company $company, string $product): Builder
    {
        return CompanyUser::query()->with('user')
            ->where('company_id', $company->id)
            ->where('status', '!=', CompanyUser::STATUS_REMOVED)
            ->whereIn('id', ProductAccess::query()->active()->where('company_id', $company->id)->where('product', $product)->select('company_user_id'));
    }

    /**
     * Membership ids of the company's owners, so an app can make them its first administrators.
     *
     * @return list<string>
     */
    public function ownerMembershipIds(Company $company): array
    {
        return $this->currentCompany->runAs($company, fn (): array => RoleAssignment::query()->active()
            ->whereHas('role', fn (Builder $query) => $query->where('key', Role::OWNER))
            ->distinct()->pluck('company_user_id')->all());
    }

    /**
     * A person as the app sees them. The id is the same as the "sub" an app receives when the person signs in.
     *
     * @param  list<string>  $ownerMembershipIds
     * @return array<string, mixed>
     */
    public static function person(CompanyUser $membership, array $ownerMembershipIds): array
    {
        return [
            'id' => $membership->user_id,
            'name' => $membership->user->name,
            'email' => $membership->user->email,
            // active | suspended (in this company) | disabled (the whole account, by Short Teams)
            'status' => match (true) {
                ! $membership->user->isActive() => 'disabled',
                $membership->status === CompanyUser::STATUS_SUSPENDED => 'suspended',
                default => 'active',
            },
            'is_owner' => in_array($membership->id, $ownerMembershipIds, true),
        ];
    }

    /**
     * An agreement as an app sees it: its plan and dates, never its price.
     *
     * @return array<string, mixed>
     */
    private static function agreement(CompanySubscription $agreement, CarbonImmutable $on): array
    {
        return [
            'plan_name' => $agreement->plan_name,
            'state' => $agreement->stateOn($on),
            'starts_on' => $agreement->starts_on->toDateString(),
            'ends_on' => $agreement->ends_on?->toDateString(),
            'people_limit' => $agreement->employee_limit,
        ];
    }
}
