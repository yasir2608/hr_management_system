<?php

namespace Tests\Feature\ShortApps;

use App\Models\BillingPlan;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\CompanySubscription;
use App\Models\CompanyUser;
use App\Models\ProductAccess;
use App\Models\User;
use App\Models\WorkShift;
use App\Tenancy\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Once;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\Concerns\InteractsWithCompany;
use Tests\TestCase;

/**
 * The accounts API: Short Ticketing's server, signed in as the app itself, reads the companies that have Ticketing and
 * their people with Ticketing access, and nothing else.
 */
class AccountsApiTest extends TestCase
{
    use InteractsWithCompany, RefreshDatabase;

    private const REDIRECT = 'https://tickets.example.test/auth/callback';

    private Client $ticketing;

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_file(Passport::keyPath('oauth-private.key'))) {
            $this->artisan('passport:keys');
        }

        $this->ticketing = $this->registerApp('tickets');

        // Northstar started with Ticketing; Sarah (the owner) has access.
        $this->setUpCompany(['name' => 'Northstar Studio', 'started_with' => 'tickets']);
        $this->asCompany(fn () => CompanySetting::query()->create(['timezone' => 'Asia/Karachi', 'currency_code' => 'PKR', 'work_days' => [1, 2, 3, 4, 5]]));
        $this->giveAccess($this->member);
    }

    private function registerApp(?string $product): Client
    {
        return Passport::client()->newQuery()->forceCreate([
            'name' => 'Test app', 'product' => $product, 'secret' => Str::random(40), 'redirect_uris' => [self::REDIRECT],
            'grant_types' => ['authorization_code', 'refresh_token', 'client_credentials'], 'revoked' => false,
        ]);
    }

    private function giveAccess(User $user, ?Company $company = null, string $product = 'tickets'): void
    {
        $company ??= $this->company;
        $membership = CompanyUser::query()->where('company_id', $company->id)->where('user_id', $user->id)->firstOrFail();
        ProductAccess::query()->create(['company_id' => $company->id, 'company_user_id' => $membership->id, 'product' => $product, 'granted_by' => $this->member->id]);
    }

    private function agreement(Company $company, string $product, array $attributes = []): void
    {
        $plan = BillingPlan::query()->firstOrCreate(['name' => "Plan {$product}"], [
            'product' => $product, 'price_basis' => 'per_employee', 'price' => 4, 'currency' => 'USD', 'billing_period' => 'monthly',
        ]);

        CompanySubscription::query()->create([
            'company_id' => $company->id, 'product' => $product, 'billing_plan_id' => $plan->id, 'plan_name' => $plan->name,
            'price_basis' => 'per_employee', 'price' => 4, 'currency' => 'USD', 'billing_period' => 'monthly',
            'starts_on' => now()->subMonth()->toDateString(), 'status' => 'active', 'notes' => 'Internal: agreed on a call', ...$attributes,
        ]);
    }

    /**
     * The app's server asks for its own token with its id and secret (OAuth 2 client credentials).
     */
    private function appToken(?Client $app = null): string
    {
        $app ??= $this->ticketing;
        $this->app['auth']->forgetGuards();

        return $this->withoutToken()->post('/api/oauth/token', [
            'grant_type' => 'client_credentials',
            'client_id' => $app->id,
            'client_secret' => $app->plainSecret,
        ], ['Accept' => 'application/json'])->assertOk()->json('access_token');
    }

    private function asApp(string $path, ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token ?? $this->appToken())->getJson('/api/accounts'.$path);
    }

    public function test_ticketing_reads_a_company_and_its_people_with_access(): void
    {
        $bob = $this->addMember($this->company, status: CompanyUser::STATUS_SUSPENDED);
        $this->giveAccess($bob);
        $erin = $this->addMember($this->company);
        $this->giveAccess($erin);
        $erin->forceFill(['status' => User::STATUS_DISABLED])->save();
        $this->addMember($this->company); // no Ticketing access
        $dave = $this->addMember($this->company, status: CompanyUser::STATUS_REMOVED);
        $this->giveAccess($dave);
        $revoked = $this->addMember($this->company);
        $this->giveAccess($revoked);
        ProductAccess::query()->whereHas('membership', fn ($query) => $query->where('user_id', $revoked->id))->update(['revoked_at' => now()]);

        $this->asApp("/companies/{$this->company->id}")->assertOk()->assertExactJson(['data' => [
            'id' => $this->company->id,
            'name' => 'Northstar Studio',
            'legal_name' => $this->company->legal_name,
            'country_code' => $this->company->country_code,
            'timezone' => 'Asia/Karachi',
            'status' => 'active',
            'products' => ['tickets'],
            'working_time' => null,
            'subscription' => ['product' => 'tickets', 'in_use' => true, 'state' => 'unbilled', 'current' => null, 'upcoming' => null],
        ]]);

        $people = $this->asApp("/companies/{$this->company->id}/people")->assertOk()->assertJsonPath('meta.total', 3);
        $this->assertEqualsCanonicalizing([
            ['id' => $this->member->id, 'name' => $this->member->name, 'email' => $this->member->email, 'status' => 'active', 'is_owner' => true],
            ['id' => $bob->id, 'name' => $bob->name, 'email' => $bob->email, 'status' => 'suspended', 'is_owner' => false],
            ['id' => $erin->id, 'name' => $erin->name, 'email' => $erin->email, 'status' => 'disabled', 'is_owner' => false],
        ], $people->json('data'));

        $this->asApp("/companies/{$this->company->id}/people?per_page=2")->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('meta.last_page', 2)->assertJsonPath('meta.per_page', 2);
    }

    public function test_a_company_without_ticketing_is_refused(): void
    {
        $hrOnly = Company::factory()->create(['name' => 'Short HR Co']);
        $this->addMember($hrOnly, $this->member);
        $this->giveAccess($this->member, $hrOnly, 'messages');

        $this->asApp("/companies/{$hrOnly->id}")->assertForbidden()->assertJsonPath('code', 'PRODUCT_NOT_SUBSCRIBED');
        $this->asApp("/companies/{$hrOnly->id}/people")->assertForbidden()->assertJsonPath('code', 'PRODUCT_NOT_SUBSCRIBED');
        $this->asApp('/companies/'.Str::ulid())->assertNotFound();

        // Short Messaging sees the companies that have Messaging instead, and Northstar is not one of them.
        $messaging = $this->registerApp('messages');
        $this->agreement($hrOnly, 'messages');
        $this->asApp("/companies/{$hrOnly->id}", $this->appToken($messaging))->assertOk()->assertJsonPath('data.subscription.product', 'messages');
        $this->asApp("/companies/{$this->company->id}", $this->appToken($messaging))->assertForbidden();
    }

    public function test_a_company_says_which_short_products_it_can_use(): void
    {
        $both = Company::factory()->create(['name' => 'Short HR Co', 'started_with' => 'hr']);
        $this->agreement($both, 'tickets');

        $this->asApp("/companies/{$both->id}")->assertOk()->assertJsonPath('data.products', ['hr', 'tickets']);
    }

    public function test_a_company_with_short_hr_shares_its_working_week(): void
    {
        $both = Company::factory()->create(['name' => 'Short HR Co', 'started_with' => 'hr']);
        $this->agreement($both, 'tickets');
        $this->asApp("/companies/{$both->id}")->assertOk()->assertJsonPath('data.working_time', null);

        app(CurrentCompany::class)->runAs($both, fn () => CompanySetting::query()->create(['timezone' => 'Europe/London', 'currency_code' => 'GBP', 'work_days' => [1, 2, 3, 4]]));
        $this->asApp("/companies/{$both->id}")->assertJsonPath('data.working_time', ['days' => [1, 2, 3, 4], 'start' => null, 'end' => null]);

        app(CurrentCompany::class)->runAs($both, function (): void {
            WorkShift::query()->create(['name' => 'Day', 'is_default' => true])->setRules(
                ['start_time' => '08:30', 'end_time' => '16:30', 'late_grace_minutes' => 0, 'break_minutes' => 0, 'early_leave_grace_minutes' => 0, 'follows_daylight_saving' => true],
                null,
            );
        });
        $this->asApp("/companies/{$both->id}")->assertJsonPath('data.working_time', ['days' => [1, 2, 3, 4], 'start' => '08:30', 'end' => '16:30']);
    }

    public function test_the_company_list_holds_only_companies_with_ticketing_and_their_status(): void
    {
        $hrOnly = Company::factory()->create(['name' => 'Short HR Co']);
        $added = Company::factory()->create(['name' => 'Added Ticketing']);
        $this->agreement($added, 'tickets', ['status' => 'trial', 'employee_limit' => 25]);
        $ended = Company::factory()->create(['name' => 'Dropped Ticketing']);
        $this->agreement($ended, 'tickets', ['starts_on' => now()->subYear()->toDateString(), 'ends_on' => now()->subMonth()->toDateString()]);
        $suspended = Company::factory()->create(['name' => 'Suspended Co', 'started_with' => 'tickets', 'status' => Company::STATUS_SUSPENDED]);

        $companies = collect($this->asApp('/companies')->assertOk()->assertJsonPath('meta.total', 4)->json('data'))->keyBy('name');

        $this->assertFalse($companies->has($hrOnly->name));
        $this->assertEquals(['state' => 'trial', 'in_use' => true], collect($companies['Added Ticketing']['subscription'])->only(['state', 'in_use'])->all());
        $this->assertSame([
            'plan_name' => 'Plan tickets', 'state' => 'trial', 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => null, 'people_limit' => 25,
        ], $companies['Added Ticketing']['subscription']['current']);
        $this->assertEquals(['state' => 'not_subscribed', 'in_use' => false], collect($companies['Dropped Ticketing']['subscription'])->only(['state', 'in_use'])->all());
        $this->assertSame('suspended', $companies['Suspended Co']['status']);
        $this->assertSame([], $companies['Suspended Co']['products']);
        $this->assertSame(['hr'], $companies['Dropped Ticketing']['products']);
        $this->assertFalse($companies['Suspended Co']['subscription']['in_use']);

        // Prices and internal notes stay in Short HR.
        $this->assertStringNotContainsString('price', json_encode($companies->all()));
        $this->assertStringNotContainsString('Internal', json_encode($companies->all()));
    }

    public function test_only_a_registered_apps_own_token_is_accepted(): void
    {
        $this->getJson("/api/accounts/companies/{$this->company->id}")->assertUnauthorized()->assertJsonPath('code', 'INVALID_TOKEN');

        // A Short HR session is not an app.
        $this->withToken($this->member->createToken('web')->plainTextToken)->getJson('/api/accounts/companies')->assertUnauthorized();

        // Nor is a person's "Sign in with Short" token, even though the app received it.
        $verifier = Str::random(64);
        $authorized = $this->actingAs($this->member)->postJson('/api/oauth/authorize', [
            'response_type' => 'code', 'client_id' => $this->ticketing->id, 'redirect_uri' => self::REDIRECT,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
        ])->assertOk();
        parse_str((string) parse_url($authorized->json('redirect_to'), PHP_URL_QUERY), $query);
        $this->app['auth']->forgetGuards();
        $personToken = $this->withoutToken()->post('/api/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $this->ticketing->id, 'client_secret' => $this->ticketing->plainSecret,
            'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier, 'code' => $query['code'],
        ], ['Accept' => 'application/json'])->assertOk()->json('access_token');
        $this->asApp('/companies', $personToken)->assertForbidden()->assertJsonPath('code', 'APP_TOKEN_REQUIRED');

        // An app's own token is not a person's sign-in either.
        $appToken = $this->appToken();
        $this->app['auth']->forgetGuards();
        $this->withToken($appToken)->getJson('/api/oauth/userinfo')->assertUnauthorized();

        // An app registered without a product, or one whose registration was revoked, reads nothing.
        $unregistered = app(ClientRepository::class)->createClientCredentialsGrantClient('Script');
        $this->asApp('/companies', $this->appToken($unregistered))->assertForbidden()->assertJsonPath('code', 'APP_NOT_REGISTERED');

        $this->ticketing->forceFill(['revoked' => true])->save();
        Once::flush();
        $this->asApp('/companies', $appToken)->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($personToken)->getJson('/api/oauth/userinfo')->assertUnauthorized();
    }

    public function test_account_calls_do_not_use_up_the_sign_in_allowance(): void
    {
        $this->getJson('/api/accounts/companies')->assertUnauthorized();

        // The first sign-in call still has the whole allowance: the account call was counted on its own.
        $this->postJson('/api/oauth/token')->assertHeader('X-RateLimit-Remaining', '299');
        $this->postJson('/api/oauth/revoke')->assertHeader('X-RateLimit-Remaining', '298');
    }
}
