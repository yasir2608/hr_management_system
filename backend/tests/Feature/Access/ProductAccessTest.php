<?php

namespace Tests\Feature\Access;

use App\Models\BillingPlan;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\CompanyUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithCompany;
use Tests\TestCase;

class ProductAccessTest extends TestCase
{
    use InteractsWithCompany, RefreshDatabase;

    private User $alice;

    private User $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 10:00:00');
        $this->setUpCompany(['name' => 'Northstar Studio']);
        $this->alice = $this->addMember($this->company, User::factory()->create(['name' => 'Alice']), role: 'employee');
        $this->bob = $this->addMember($this->company, User::factory()->create(['name' => 'Bob']), role: 'employee');
    }

    private function subscribe(string $product, ?Company $company = null): void
    {
        $plan = BillingPlan::query()->firstOrCreate(['name' => "Plan {$product}"], [
            'product' => $product, 'price_basis' => 'flat', 'price' => 10, 'currency' => 'USD', 'billing_period' => 'monthly',
        ]);

        CompanySubscription::query()->create([
            'company_id' => ($company ?? $this->company)->id, 'product' => $product, 'billing_plan_id' => $plan->id, 'plan_name' => $plan->name,
            'price_basis' => 'flat', 'price' => 10, 'currency' => 'USD', 'billing_period' => 'monthly', 'starts_on' => '2026-06-01', 'status' => 'active',
        ]);
    }

    private function membershipId(User $user, ?Company $company = null): string
    {
        return CompanyUser::query()->where('company_id', ($company ?? $this->company)->id)->where('user_id', $user->id)->value('id');
    }

    private function setAccess(array $users, bool $access): TestResponse
    {
        return $this->inCompany()->postJson('/api/company/products/tickets/access', [
            'membership_ids' => array_map(fn (User $user): string => $this->membershipId($user), $users), 'access' => $access,
        ]);
    }

    public function test_an_administrator_gives_and_removes_ticketing_access_and_each_change_is_recorded(): void
    {
        $this->subscribe('hr');
        $this->subscribe('tickets');

        $this->setAccess([$this->alice, $this->bob], true)->assertOk()->assertJsonPath('changed', 2)->assertJsonPath('message', '2 people can now use Short Ticketing.');
        $this->setAccess([$this->alice], true)->assertOk()->assertJsonPath('changed', 0);

        $list = $this->inCompany()->getJson('/api/company/products/tickets/access')->assertOk()
            ->assertJsonPath('name', 'Short Ticketing')->assertJsonPath('subscribed', true)->json('people');
        $this->assertSame(['Alice' => true, 'Bob' => true], collect($list)->whereIn('name', ['Alice', 'Bob'])->pluck('has_access', 'name')->all());
        $this->assertFalse(collect($list)->firstWhere('user_id', $this->member->id)['has_access']);

        $this->setAccess([$this->bob], false)->assertOk()->assertJsonPath('message', '1 person can no longer use Short Ticketing.');
        $this->assertDatabaseHas('product_access', ['company_user_id' => $this->membershipId($this->bob), 'product' => 'tickets', 'revoked_by' => $this->member->id]);
        $this->assertFalse(collect($this->inCompany()->getJson('/api/company/products/tickets/access')->json('people'))->firstWhere('name', 'Bob')['has_access']);

        $this->assertDatabaseHas('activity_log', ['company_id' => $this->company->id, 'action' => 'product.access_given', 'description' => 'Short Ticketing access given to Alice']);
        $this->assertDatabaseHas('activity_log', ['company_id' => $this->company->id, 'action' => 'product.access_removed', 'description' => 'Short Ticketing access removed from Bob']);
    }

    public function test_access_can_only_be_given_while_the_company_has_the_product(): void
    {
        $this->setAccess([$this->alice], true)->assertStatus(422)->assertJsonPath('code', 'PRODUCT_NOT_SUBSCRIBED');
        $this->inCompany()->getJson('/api/company/products/tickets/access')->assertOk()->assertJsonPath('subscribed', false);
        $this->setAccess([$this->alice], false)->assertOk()->assertJsonPath('changed', 0);
    }

    public function test_a_company_with_only_ticketing_can_manage_who_uses_it(): void
    {
        $this->company->forceFill(['started_with' => 'tickets'])->save();
        $this->subscribe('tickets');

        $this->inCompany()->getJson('/api/employees')->assertForbidden();
        $this->setAccess([$this->alice], true)->assertOk()->assertJsonPath('changed', 1);
    }

    public function test_people_from_another_company_and_unknown_products_are_refused(): void
    {
        $this->subscribe('tickets');
        $other = Company::factory()->create();
        $stranger = $this->addMember($other);

        $this->inCompany()->postJson('/api/company/products/tickets/access', ['membership_ids' => [$this->membershipId($stranger, $other)], 'access' => true])
            ->assertJsonValidationErrors('membership_ids.0');
        $this->inCompany()->getJson('/api/company/products/hr/access')->assertNotFound();
        $this->inCompany()->getJson('/api/company/products/payroll/access')->assertNotFound();
    }

    public function test_only_people_who_manage_users_can_change_access(): void
    {
        $this->subscribe('tickets');

        $this->inCompany($this->alice)->postJson('/api/company/products/tickets/access', ['membership_ids' => [$this->membershipId($this->bob)], 'access' => true])
            ->assertForbidden();
        $this->inCompany($this->alice)->getJson('/api/company/products/tickets/access')->assertForbidden();
    }

    public function test_removing_someone_from_the_company_removes_their_product_access(): void
    {
        $this->subscribe('hr');
        $this->subscribe('tickets');
        $this->setAccess([$this->alice], true)->assertOk();

        $this->inCompany()->postJson("/api/users/{$this->membershipId($this->alice)}/remove")->assertOk();

        $this->assertDatabaseMissing('product_access', ['company_user_id' => $this->membershipId($this->alice), 'revoked_at' => null]);
        $this->assertDatabaseHas('product_access', ['company_user_id' => $this->membershipId($this->alice), 'product' => 'tickets']);
    }
}
