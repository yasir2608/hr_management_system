<?php

namespace Tests\Feature\Company;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\ProductAccess;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithCompany;
use Tests\Concerns\InteractsWithShortApps;
use Tests\TestCase;

/**
 * The product switcher's list: another Short app appears only when the company has it and the person has access.
 */
class ProductSwitcherTest extends TestCase
{
    use InteractsWithCompany, InteractsWithShortApps, RefreshDatabase;

    private const TICKETING = ['product' => 'tickets', 'name' => 'Short Ticketing', 'url' => 'https://tickets.example.test'];

    private User $alice;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.tickets_url' => self::TICKETING['url']]);
        // An HR company that added Ticketing. Sarah (the owner) has access; Alice does not.
        $this->setUpCompany(['name' => 'Northstar Studio']);
        $this->agreement($this->company, 'tickets');
        $this->giveAccess($this->member);
        $this->alice = $this->memberWithRole(Role::EMPLOYEE);
    }

    /**
     * @return list<array<string, string>>
     */
    private function appsFor(User $user, ?Company $company = null): array
    {
        return $this->inCompany($user, $company)->getJson('/api/company')->assertOk()->json('apps');
    }

    public function test_ticketing_is_listed_only_for_people_who_have_access(): void
    {
        $this->assertSame([self::TICKETING], $this->appsFor($this->member));
        $this->assertSame([], $this->appsFor($this->alice));

        $this->giveAccess($this->alice);
        $this->assertSame([self::TICKETING], $this->appsFor($this->alice));

        ProductAccess::query()->update(['revoked_at' => now()]);
        $this->assertSame([], $this->appsFor($this->alice));
        $this->assertSame([], $this->appsFor($this->member));
    }

    public function test_access_alone_is_not_enough_without_the_company_having_ticketing(): void
    {
        $hrOnly = Company::factory()->create(['name' => 'Short HR Co']);
        $this->addMember($hrOnly, $this->member);
        $this->giveAccess($this->member, $hrOnly);

        $this->assertSame([], $this->appsFor($this->member, $hrOnly));

        $this->travel(2)->months();
        $this->company->subscriptions()->update(['ends_on' => now()->subDay()->toDateString()]);
        $this->assertSame([], $this->appsFor($this->member));
    }

    public function test_a_ticketing_only_company_is_offered_ticketing_and_no_hr(): void
    {
        $desk = Company::factory()->create(['name' => 'Helpdesk Co', 'started_with' => 'tickets']);
        $this->addMember($desk, $this->member);
        $this->giveAccess($this->member, $desk);

        $response = $this->inCompany($this->member, $desk)->getJson('/api/company')->assertOk();
        $response->assertJsonPath('products', ['tickets'])->assertJsonPath('apps', [self::TICKETING]);
    }

    public function test_nothing_is_listed_when_ticketings_address_is_not_set(): void
    {
        config(['app.tickets_url' => '']);

        $this->assertSame([], $this->appsFor($this->member));
    }

    public function test_short_teams_support_access_is_offered_no_apps(): void
    {
        $support = User::factory()->create(['platform_role' => 'support']);
        $this->actingAs($support)->postJson('/api/platform/support-access', [
            'company_id' => $this->company->id, 'reason' => 'Checking the switcher for a support ticket.', 'minutes' => 30,
        ])->assertCreated();

        $this->assertSame([], $this->appsFor($support));
        $this->assertSame(0, CompanyUser::query()->where('user_id', $support->id)->count());
    }
}
