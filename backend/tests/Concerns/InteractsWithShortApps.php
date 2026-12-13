<?php

namespace Tests\Concerns;

use App\Models\AppNotice;
use App\Models\BillingPlan;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\CompanyUser;
use App\Models\ProductAccess;
use App\Models\ShortApp;
use App\Models\User;
use Closure;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

/**
 * For tests of change notices: a registered Short Ticketing that asked for them.
 */
trait InteractsWithShortApps
{
    protected function registerTicketingForNotices(?string $url = 'https://tickets.example.test/short/notices'): ShortApp
    {
        /** @var ShortApp $app */
        $app = Passport::client()->newQuery()->forceCreate([
            'name' => 'Short Ticketing', 'product' => 'tickets', 'secret' => Str::random(40),
            'redirect_uris' => ['https://tickets.example.test/auth/callback'], 'grant_types' => ['client_credentials'],
            'notice_url' => $url, 'notice_secret' => 'whsec_'.base64_encode(str_repeat('k', 32)), 'revoked' => false,
        ]);

        return $app;
    }

    protected function giveAccess(User $user, ?Company $company = null): ProductAccess
    {
        $company ??= $this->company;
        $membership = CompanyUser::query()->where('company_id', $company->id)->where('user_id', $user->id)->firstOrFail();

        return ProductAccess::query()->create(['company_id' => $company->id, 'company_user_id' => $membership->id, 'product' => 'tickets', 'granted_by' => $user->id]);
    }

    protected function membershipId(User $user): string
    {
        return CompanyUser::query()->where('company_id', $this->company->id)->where('user_id', $user->id)->value('id');
    }

    protected function agreement(Company $company, string $product, array $attributes = []): CompanySubscription
    {
        $plan = BillingPlan::query()->firstOrCreate(['name' => "Plan {$product}"], [
            'product' => $product, 'price_basis' => 'per_employee', 'price' => 4, 'currency' => 'USD', 'billing_period' => 'monthly',
        ]);

        return CompanySubscription::query()->create([
            'company_id' => $company->id, 'product' => $product, 'billing_plan_id' => $plan->id, 'plan_name' => $plan->name,
            'price_basis' => 'per_employee', 'price' => 4, 'currency' => 'USD', 'billing_period' => 'monthly',
            'starts_on' => now()->subMonth()->toDateString(), 'status' => 'active', ...$attributes,
        ]);
    }

    /**
     * The notices written while the action ran, oldest first.
     *
     * @return list<AppNotice>
     */
    protected function noticesFrom(Closure $action): array
    {
        $before = AppNotice::query()->pluck('id')->all();
        $action();

        return AppNotice::query()->whereNotIn('id', $before)->orderBy('id')->get()->all();
    }

    /**
     * @return list<string>
     */
    protected function eventsFrom(Closure $action): array
    {
        return array_map(fn (AppNotice $notice): string => $notice->event, $this->noticesFrom($action));
    }
}
