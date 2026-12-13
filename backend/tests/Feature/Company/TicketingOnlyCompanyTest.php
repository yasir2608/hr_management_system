<?php

namespace Tests\Feature\Company;

use App\Models\BillingPlan;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\CompanyUser;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithCompany;
use Tests\TestCase;

/**
 * Acceptance example "Separate subscription", on the Short HR side: a company can take Short Ticketing without
 * Short HR. Its people sign in through Short HR and use the shared account pages, but no Short HR page is open.
 */
class TicketingOnlyCompanyTest extends TestCase
{
    use InteractsWithCompany, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 10:00:00');
    }

    /**
     * @return array<string, mixed>
     */
    private function signUp(array $company = []): array
    {
        return [
            'company' => ['name' => 'Helpdesk Co', 'country_code' => 'GB', ...$company],
            'admin' => ['name' => 'Tara Quinn', 'email' => 'tara@helpdesk.example', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1'],
        ];
    }

    private function agreement(Company $company, string $product, string $startsOn, ?string $endsOn = null): void
    {
        $plan = BillingPlan::query()->firstOrCreate(['name' => "Plan {$product}"], [
            'product' => $product, 'price_basis' => 'flat', 'price' => 10, 'currency' => 'USD', 'billing_period' => 'monthly',
        ]);

        CompanySubscription::query()->create([
            'company_id' => $company->id, 'product' => $product, 'billing_plan_id' => $plan->id, 'plan_name' => $plan->name,
            'price_basis' => 'flat', 'price' => 10, 'currency' => 'USD', 'billing_period' => 'monthly',
            'starts_on' => $startsOn, 'ends_on' => $endsOn, 'status' => 'active',
        ]);
    }

    public function test_a_company_can_sign_up_for_ticketing_only(): void
    {
        $response = $this->postJson('/api/auth/register-company', $this->signUp(['started_with' => 'tickets']))
            ->assertCreated()
            ->assertJsonPath('user.companies.0.can_enter', true)
            ->assertJsonPath('user.companies.0.has_hr', false)
            ->assertJsonPath('user.companies.0.products', ['tickets']);

        $company = Company::query()->where('name', 'Helpdesk Co')->firstOrFail();
        $this->assertSame('tickets', $company->started_with);
        $this->assertFalse($company->canUse('hr'));
        $this->assertDatabaseHas('product_access', ['company_id' => $company->id, 'product' => 'tickets', 'revoked_at' => null]);
        $this->assertDatabaseHas('activity_log', ['company_id' => $company->id, 'action' => 'company.created']);
        $this->assertNotEmpty($response->json('token'));
    }

    public function test_a_company_signs_up_for_short_hr_unless_it_chooses_otherwise(): void
    {
        $this->postJson('/api/auth/register-company', $this->signUp())->assertCreated()
            ->assertJsonPath('user.companies.0.has_hr', true)->assertJsonPath('user.companies.0.products', ['hr']);

        $company = Company::query()->where('name', 'Helpdesk Co')->firstOrFail();
        $this->assertSame('hr', $company->started_with);
        $this->assertDatabaseCount('product_access', 0);

        $this->postJson('/api/auth/register-company', $this->signUp(['started_with' => 'messages']))->assertJsonValidationErrors('company.started_with');
    }

    public function test_operations_create_a_ticketing_only_company(): void
    {
        Notification::fake();
        $ops = User::factory()->operations()->create();
        $payload = $this->signUp(['started_with' => 'tickets']);
        unset($payload['admin']['password'], $payload['admin']['password_confirmation']);

        $id = $this->actingAs($ops)->postJson('/api/platform/companies', $payload)->assertCreated()->json('company.id');

        $this->assertDatabaseHas('platform_activity', ['company_id' => $id, 'action' => 'company.created', 'description' => 'Company Helpdesk Co created for Short Ticketing with tara@helpdesk.example as administrator']);
        $this->actingAs($ops)->getJson("/api/platform/companies/{$id}")->assertOk()
            ->assertJsonPath('company.started_with', 'tickets')->assertJsonPath('company.products', ['tickets']);
        $this->assertSame(['tickets'], collect($this->actingAs($ops)->getJson('/api/platform/companies')->json('data'))->firstWhere('id', $id)['products']);
    }

    public function test_its_people_sign_in_and_use_the_shared_account_pages_but_no_short_hr_page(): void
    {
        $this->setUpCompany(['name' => 'Helpdesk Co', 'started_with' => 'tickets']);
        $this->member->forceFill(['password' => 'secret-pass-1'])->save();

        $this->postJson('/api/auth/login', ['email' => $this->member->email, 'password' => 'secret-pass-1', 'portal' => 'company'])->assertOk()
            ->assertJsonPath('user.companies.0.can_enter', true)->assertJsonPath('user.companies.0.has_hr', false);

        $this->inCompany()->getJson('/api/company')->assertOk()->assertJsonPath('products', ['tickets'])->assertJsonPath('name', 'Helpdesk Co');
        foreach (['/api/company/profile', '/api/company/sign-in-settings', '/api/users', '/api/invitations', '/api/roles', '/api/activity', '/api/company/products', '/api/company/billing', '/api/company/products/tickets/access'] as $path) {
            $this->inCompany()->getJson($path)->assertOk();
        }
        $this->inCompany()->postJson('/api/invitations', ['email' => 'new@helpdesk.example', 'role_id' => $this->asCompany(fn () => Role::query()->where('key', Role::EMPLOYEE)->value('id')), 'scope_type' => 'company'])->assertCreated();

        foreach (['/api/employees', '/api/leave/requests', '/api/dashboard/me', '/api/notifications/count', '/api/search?q=ta', '/api/company/regional-settings'] as $path) {
            $this->inCompany()->getJson($path)->assertForbidden()->assertJsonPath('code', 'PRODUCT_NOT_SUBSCRIBED');
        }
    }

    public function test_adding_short_hr_opens_it_and_dropping_ticketing_leaves_short_hr_alone(): void
    {
        $this->setUpCompany(['name' => 'Helpdesk Co', 'started_with' => 'tickets']);
        $this->agreement($this->company, 'tickets', '2026-01-01', '2026-06-30');
        $this->agreement($this->company, 'hr', '2026-06-01');

        $this->inCompany()->getJson('/api/employees')->assertOk();
        $this->assertSame(['hr', 'tickets'], $this->company->productsInUse());
        $billing = $this->inCompany()->getJson('/api/company/billing')->assertOk();
        $this->assertSame(['hr', 'tickets'], collect($billing->json('agreements'))->pluck('product')->all());
        $billing->assertJsonPath('agreements.1.name', 'Short Ticketing')->assertJsonPath('agreements.1.current.net_price', '10.00')->assertJsonPath('current.plan_name', 'Plan hr');

        $this->travelTo('2026-07-01 09:00:00');
        $this->assertSame(['hr'], $this->company->fresh()->productsInUse());
        $this->inCompany()->getJson('/api/employees')->assertOk();
    }

    public function test_the_owner_of_a_company_whose_only_product_ended_still_sees_its_account(): void
    {
        $this->setUpCompany(['name' => 'Helpdesk Co', 'started_with' => 'tickets']);
        $this->agreement($this->company, 'tickets', '2026-01-01', '2026-06-14');

        $this->actingAs($this->member)->getJson('/api/auth/me')->assertOk()
            ->assertJsonPath('companies.0.can_enter', true)->assertJsonPath('companies.0.products', []);
        $this->inCompany()->getJson('/api/company/billing')->assertOk();
        $this->inCompany()->postJson('/api/company/products/tickets/requests', ['action' => 'add'])->assertCreated();
        $this->inCompany()->getJson('/api/employees')->assertForbidden();
    }

    public function test_a_ticketing_company_keeps_ticketing_until_its_plan_is_recorded(): void
    {
        $this->setUpCompany(['name' => 'Helpdesk Co', 'started_with' => 'tickets']);

        $this->assertTrue($this->company->canUse('tickets'));
        $this->agreement($this->company, 'tickets', '2026-07-01');
        $this->assertTrue($this->company->canUse('tickets'), 'A plan that starts later does not lock the company out.');

        $member = CompanyUser::query()->where('company_id', $this->company->id)->firstOrFail();
        $this->assertTrue($member->isActive());
    }
}
