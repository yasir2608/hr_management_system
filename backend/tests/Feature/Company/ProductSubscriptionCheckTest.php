<?php

namespace Tests\Feature\Company;

use App\Models\BillingPlan;
use App\Models\Company;
use App\Models\CompanySubscription;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class ProductSubscriptionCheckTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 10:00:00');
        $this->company = Company::factory()->create();
    }

    private function agreement(string $product, string $startsOn, ?string $endsOn = null, string $status = 'active', ?Company $company = null): void
    {
        $plan = BillingPlan::query()->firstOrCreate(['name' => "Plan {$product}"], [
            'product' => $product, 'price_basis' => 'flat', 'price' => 10, 'currency' => 'USD', 'billing_period' => 'monthly',
        ]);

        CompanySubscription::query()->create([
            'company_id' => ($company ?? $this->company)->id, 'product' => $product, 'billing_plan_id' => $plan->id, 'plan_name' => $plan->name,
            'price_basis' => 'flat', 'price' => 10, 'currency' => 'USD', 'billing_period' => 'monthly',
            'starts_on' => $startsOn, 'ends_on' => $endsOn, 'status' => $status,
        ]);
    }

    public function test_an_active_agreement_in_force_gives_the_product(): void
    {
        $this->agreement('hr', '2026-01-01');

        $this->assertTrue($this->company->subscribesTo('hr'));
    }

    public function test_a_trial_counts_as_subscribed(): void
    {
        $this->agreement('tickets', '2026-06-01', status: 'trial');

        $this->assertTrue($this->company->subscribesTo('tickets'));
    }

    public function test_no_agreement_means_not_subscribed(): void
    {
        $this->assertFalse($this->company->subscribesTo('hr'));
        $this->assertFalse($this->company->subscribesTo('tickets'));
    }

    public function test_an_ended_or_upcoming_agreement_does_not_count_and_the_end_date_is_the_last_day(): void
    {
        $this->agreement('hr', '2026-01-01', '2026-06-15');
        $this->agreement('tickets', '2026-07-01');

        $this->assertTrue($this->company->subscribesTo('hr'));
        $this->assertFalse($this->company->subscribesTo('hr', CarbonImmutable::parse('2026-06-16')));
        $this->assertFalse($this->company->subscribesTo('tickets'));
        $this->assertTrue($this->company->subscribesTo('tickets', CarbonImmutable::parse('2026-07-01')));
    }

    public function test_products_and_companies_do_not_mix(): void
    {
        $other = Company::factory()->create();
        $this->agreement('tickets', '2026-01-01');
        $this->agreement('hr', '2026-01-01', company: $other);

        $this->assertTrue($this->company->subscribesTo('tickets'));
        $this->assertFalse($this->company->subscribesTo('hr'));
        $this->assertTrue($other->subscribesTo('hr'));
        $this->assertFalse($other->subscribesTo('tickets'));
    }

    public function test_an_unknown_product_is_a_programming_error(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->company->subscribesTo('payroll');
    }
}
