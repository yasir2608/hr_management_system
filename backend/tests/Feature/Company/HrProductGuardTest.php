<?php

namespace Tests\Feature\Company;

use App\Models\BillingPlan;
use App\Models\CompanySubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithCompany;
use Tests\TestCase;

class HrProductGuardTest extends TestCase
{
    use InteractsWithCompany, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 10:00:00');
        $this->setUpCompany(['name' => 'Northstar Studio']);
    }

    private function agreement(string $product, string $startsOn, ?string $endsOn = null): void
    {
        $plan = BillingPlan::query()->firstOrCreate(['name' => "Plan {$product}"], [
            'product' => $product, 'price_basis' => 'flat', 'price' => 10, 'currency' => 'USD', 'billing_period' => 'monthly',
        ]);

        CompanySubscription::query()->create([
            'company_id' => $this->company->id, 'product' => $product, 'billing_plan_id' => $plan->id, 'plan_name' => $plan->name,
            'price_basis' => 'flat', 'price' => 10, 'currency' => 'USD', 'billing_period' => 'monthly',
            'starts_on' => $startsOn, 'ends_on' => $endsOn, 'status' => 'active',
        ]);
    }

    private function assertHrOpen(): void
    {
        $this->inCompany()->getJson('/api/employees')->assertOk();
        $this->assertContains('hr', $this->inCompany()->getJson('/api/company')->assertOk()->json('products'));
        $this->actingAs($this->member)->getJson('/api/auth/me')->assertOk()
            ->assertJsonPath('companies.0.can_enter', true)->assertJsonPath('companies.0.has_hr', true);
    }

    /**
     * Short HR pages are refused. Whether the company can still be entered depends on its other products.
     */
    private function assertHrClosed(): void
    {
        $this->inCompany()->getJson('/api/employees')->assertForbidden()
            ->assertJsonPath('code', 'PRODUCT_NOT_SUBSCRIBED')->assertJsonPath('product', 'hr');
        $this->inCompany()->getJson('/api/dashboard/me')->assertForbidden()->assertJsonPath('code', 'PRODUCT_NOT_SUBSCRIBED');
        $this->actingAs($this->member)->getJson('/api/auth/me')->assertOk()->assertJsonPath('companies.0.has_hr', false);
    }

    public function test_a_company_whose_plan_was_never_recorded_keeps_short_hr(): void
    {
        $this->assertHrOpen();
    }

    public function test_a_plan_recorded_to_start_later_does_not_lock_a_new_company_out(): void
    {
        $this->agreement('hr', '2026-07-01');

        $this->assertHrOpen();
    }

    public function test_a_company_with_a_short_hr_agreement_in_force_uses_short_hr(): void
    {
        $this->agreement('hr', '2026-01-01');

        $this->assertHrOpen();
    }

    public function test_a_company_whose_short_hr_agreement_ended_is_turned_away_but_still_sees_its_billing(): void
    {
        $this->agreement('hr', '2026-01-01', '2026-06-14');

        $this->assertHrClosed();
        $this->inCompany()->getJson('/api/company/billing')->assertOk();
    }

    public function test_a_company_that_started_with_ticketing_needs_a_short_hr_agreement(): void
    {
        $this->company->forceFill(['started_with' => 'tickets'])->save();
        $this->agreement('tickets', '2026-06-01');

        $this->assertHrClosed();

        $this->agreement('hr', '2026-06-10');
        $this->assertHrOpen();
    }

    public function test_a_short_hr_company_that_adds_ticketing_before_its_short_hr_plan_is_recorded_keeps_short_hr(): void
    {
        $this->agreement('tickets', '2026-06-01');

        $this->assertHrOpen();
    }

    public function test_a_company_whose_short_hr_agreement_ended_stays_closed_even_with_ticketing(): void
    {
        $this->agreement('hr', '2026-01-01', '2026-05-31');
        $this->agreement('tickets', '2026-06-01');

        $this->assertHrClosed();
    }

    public function test_the_check_runs_before_records_are_looked_up(): void
    {
        $this->company->forceFill(['started_with' => 'tickets'])->save();

        $this->inCompany()->getJson('/api/employees/01JZZZZZZZZZZZZZZZZZZZZZZZ')->assertForbidden()->assertJsonPath('code', 'PRODUCT_NOT_SUBSCRIBED');
    }
}
