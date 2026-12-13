<?php

namespace Tests\Feature\Company;

use App\Models\BillingPlan;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\CompanyUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithCompany;
use Tests\TestCase;

class CompanyProductsTest extends TestCase
{
    use InteractsWithCompany, RefreshDatabase;

    private User $ops;

    private User $support;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 10:00:00');
        $this->setUpCompany(['name' => 'Northstar Studio']);
        $this->ops = User::factory()->create(['platform_role' => 'ops', 'can_manage_billing' => true]);
        $this->support = User::factory()->create(['platform_role' => 'support']);
    }

    private function agreement(string $product, string $startsOn, array $attributes = []): void
    {
        $plan = BillingPlan::query()->firstOrCreate(['name' => "Plan {$product}"], [
            'product' => $product, 'price_basis' => 'per_employee', 'price' => 4, 'currency' => 'USD', 'billing_period' => 'monthly',
        ]);

        CompanySubscription::query()->create([
            'company_id' => $this->company->id, 'product' => $product, 'billing_plan_id' => $plan->id, 'plan_name' => $plan->name,
            'price_basis' => 'per_employee', 'price' => 4, 'currency' => 'USD', 'billing_period' => 'monthly',
            'starts_on' => $startsOn, 'status' => 'active', 'notes' => 'Internal: agreed on a call', ...$attributes,
        ]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function products(): array
    {
        return collect($this->inCompany()->getJson('/api/company/products')->assertOk()->json('products'))->keyBy('product')->all();
    }

    public function test_the_owner_sees_short_hr_and_ticketing_as_separate_lines(): void
    {
        $this->agreement('hr', '2026-01-01');
        $this->agreement('tickets', '2026-06-01', ['discount_percent' => 15]);
        $this->inCompany()->postJson('/api/company/products/tickets/access', [
            'membership_ids' => CompanyUser::query()->where('company_id', $this->company->id)->pluck('id')->all(), 'access' => true,
        ])->assertOk();

        $products = $this->products();

        $this->assertSame(['hr', 'tickets'], array_keys($products));
        $this->assertSame(['Short HR', 'active', true, null], [$products['hr']['name'], $products['hr']['state'], $products['hr']['in_use'], $products['hr']['people_with_access']]);
        $this->assertSame(['Short Ticketing', 'active', '3.40', 1], [$products['tickets']['name'], $products['tickets']['state'], $products['tickets']['current']['net_price'], $products['tickets']['people_with_access']]);
        $this->assertArrayNotHasKey('notes', $products['tickets']['current']);
    }

    public function test_states_for_an_unbilled_short_hr_company_without_ticketing(): void
    {
        $products = $this->products();

        $this->assertSame(['unbilled', true, null], [$products['hr']['state'], $products['hr']['in_use'], $products['hr']['current']]);
        $this->assertSame(['not_subscribed', false], [$products['tickets']['state'], $products['tickets']['in_use']]);

        $this->agreement('tickets', '2026-07-01');
        $this->assertSame('upcoming', $this->products()['tickets']['state']);
    }

    public function test_asking_to_add_and_drop_a_product_goes_to_short_teams_and_can_be_withdrawn(): void
    {
        $this->inCompany()->postJson('/api/company/products/tickets/requests', ['action' => 'add', 'note' => 'About 20 people'])
            ->assertCreated()->assertJsonPath('request.action', 'add')->assertJsonPath('request.requested_by', $this->member->name);
        $this->inCompany()->postJson('/api/company/products/tickets/requests', ['action' => 'add'])
            ->assertStatus(422)->assertJsonPath('code', 'REQUEST_ALREADY_OPEN');

        $open = $this->products()['tickets']['open_request'];
        $this->assertSame(['add', 'About 20 people', 'open'], [$open['action'], $open['note'], $open['status']]);
        $this->assertDatabaseHas('activity_log', ['company_id' => $this->company->id, 'action' => 'product.add_requested']);
        $this->assertDatabaseHas('platform_activity', ['company_id' => $this->company->id, 'action' => 'product.add_requested']);

        $this->inCompany()->postJson("/api/company/product-requests/{$open['id']}/withdraw")->assertOk();
        $this->assertNull($this->products()['tickets']['open_request']);

        $this->inCompany()->postJson('/api/company/products/hr/requests', ['action' => 'drop'])->assertCreated();
    }

    public function test_requests_must_match_what_the_company_has(): void
    {
        $this->inCompany()->postJson('/api/company/products/hr/requests', ['action' => 'add'])->assertStatus(422)->assertJsonPath('code', 'PRODUCT_ALREADY_IN_USE');
        $this->inCompany()->postJson('/api/company/products/tickets/requests', ['action' => 'drop'])->assertStatus(422)->assertJsonPath('code', 'PRODUCT_NOT_SUBSCRIBED');
        $this->inCompany()->postJson('/api/company/products/tickets/requests', ['action' => 'pause'])->assertJsonValidationErrors('action');
        $this->inCompany()->postJson('/api/company/products/messages/requests', ['action' => 'add'])->assertNotFound();
    }

    public function test_only_company_administrators_see_products_and_requests_stay_within_the_company(): void
    {
        $this->inCompany($this->memberWithRole('employee'))->getJson('/api/company/products')->assertForbidden();
        $this->inCompany($this->memberWithRole('employee'))->postJson('/api/company/products/tickets/requests', ['action' => 'add'])->assertForbidden();

        $id = $this->inCompany()->postJson('/api/company/products/tickets/requests', ['action' => 'add'])->json('request.id');
        $otherOwner = $this->setUpOtherCompanyOwner();
        $this->inCompany($otherOwner['user'], $otherOwner['company'])->postJson("/api/company/product-requests/{$id}/withdraw")->assertNotFound();
    }

    public function test_staff_see_open_requests_and_operations_mark_them_handled(): void
    {
        $id = $this->inCompany()->postJson('/api/company/products/tickets/requests', ['action' => 'add', 'note' => 'About 20 people'])->json('request.id');

        $list = $this->actingAs($this->support)->getJson('/api/platform/product-requests')->assertOk();
        $list->assertJsonPath('open_count', 1)->assertJsonPath('data.0.company', 'Northstar Studio')->assertJsonPath('data.0.product', 'tickets')->assertJsonPath('can_manage', false);
        $this->actingAs($this->support)->postJson("/api/platform/product-requests/{$id}/handle")->assertForbidden();

        $this->actingAs($this->ops)->postJson("/api/platform/product-requests/{$id}/handle", ['note' => 'Recorded Tickets team from 1 July'])
            ->assertOk()->assertJsonPath('request.status', 'handled')->assertJsonPath('request.handled_by', $this->ops->name);
        $this->actingAs($this->ops)->postJson("/api/platform/product-requests/{$id}/handle")->assertStatus(422);

        $this->actingAs($this->support)->getJson('/api/platform/product-requests')->assertJsonPath('open_count', 0)->assertJsonCount(0, 'data');
        $this->actingAs($this->support)->getJson('/api/platform/product-requests?status=all')->assertJsonCount(1, 'data');
        $this->assertDatabaseHas('activity_log', ['company_id' => $this->company->id, 'action' => 'product.request_handled']);
        $this->inCompany()->getJson('/api/platform/product-requests')->assertForbidden();
    }

    /**
     * @return array{user: User, company: Company}
     */
    private function setUpOtherCompanyOwner(): array
    {
        $company = Company::factory()->create();
        $user = $this->addMember($company, role: 'owner');

        return ['user' => $user, 'company' => $company];
    }
}
