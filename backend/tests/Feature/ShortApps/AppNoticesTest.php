<?php

namespace Tests\Feature\ShortApps;

use App\Models\AppNotice;
use App\Models\BillingPlan;
use App\Models\Company;
use App\Models\Employee;
use App\Models\ProductAccess;
use App\Models\Role;
use App\Models\User;
use App\Support\AppNotices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use RuntimeException;
use Tests\Concerns\InteractsWithCompany;
use Tests\Concerns\InteractsWithShortApps;
use Tests\TestCase;

/**
 * Which change notices Short Ticketing is told about, driven through the screens that make the changes.
 */
class AppNoticesTest extends TestCase
{
    use InteractsWithCompany, InteractsWithShortApps, RefreshDatabase;

    private User $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerTicketingForNotices();
        $this->setUpCompany(['name' => 'Northstar Studio', 'started_with' => 'tickets']);
        $this->giveAccess($this->member);
        $this->bob = $this->addMember($this->company);
    }

    private function staff(): User
    {
        return User::factory()->create(['platform_role' => 'ops', 'can_manage_billing' => true]);
    }

    public function test_signing_up_for_ticketing_announces_the_subscription_and_its_first_person(): void
    {
        $notices = $this->noticesFrom(fn () => $this->postJson('/api/auth/register-company', [
            'company' => ['name' => 'Helpdesk Co', 'country_code' => 'GB', 'started_with' => 'tickets'],
            'admin' => ['name' => 'Tara Quinn', 'email' => 'tara@helpdesk.example', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1'],
        ])->assertCreated());

        $this->assertSame(['subscription.started', 'person.added'], array_column(array_map(fn (AppNotice $notice) => $notice->payload, $notices), 'event'));

        [$subscription, $person] = $notices;
        $this->assertSame('Helpdesk Co', $subscription->payload['data']['company']['name']);
        $this->assertTrue($subscription->payload['data']['company']['subscription']['in_use']);
        $this->assertSame($subscription->company_id, $person->company_id);
        $this->assertSame($person->id, $person->payload['id']);
        $this->assertSame('tickets', $person->payload['product']);
        $this->assertSame(
            ['id' => User::query()->where('email', 'tara@helpdesk.example')->value('id'), 'name' => 'Tara Quinn', 'email' => 'tara@helpdesk.example', 'status' => 'active', 'is_owner' => true],
            $person->payload['data']['person'],
        );
    }

    public function test_giving_and_removing_ticketing_access(): void
    {
        $access = fn (bool $give) => $this->inCompany()->postJson('/api/company/products/tickets/access', ['membership_ids' => [$this->membershipId($this->bob)], 'access' => $give])->assertOk();

        $this->assertSame(['person.added'], $this->eventsFrom(fn () => $access(true)));
        $this->assertSame([], $this->eventsFrom(fn () => $access(true)));

        [$removed] = $this->noticesFrom(fn () => $access(false));
        $this->assertSame('person.removed', $removed->event);
        $this->assertSame('access_removed', $removed->payload['data']['reason']);
        $this->assertSame($this->bob->id, $removed->user_id);
    }

    public function test_suspending_restoring_and_removing_a_person(): void
    {
        $this->giveAccess($this->bob);
        $path = '/api/users/'.$this->membershipId($this->bob);

        [$suspended] = $this->noticesFrom(fn () => $this->inCompany()->postJson("{$path}/suspend")->assertOk());
        $this->assertSame(['person.suspended', 'suspended'], [$suspended->event, $suspended->payload['data']['person']['status']]);
        $this->assertSame(['person.restored'], $this->eventsFrom(fn () => $this->inCompany()->postJson("{$path}/reactivate")->assertOk()));

        $notices = $this->noticesFrom(fn () => $this->inCompany()->postJson("{$path}/remove")->assertOk());
        $this->assertCount(1, $notices);
        $this->assertSame(['person.removed', 'left_company'], [$notices[0]->event, $notices[0]->payload['data']['reason']]);
    }

    public function test_ending_employment_with_access_removal_takes_ticketing_away_too(): void
    {
        $this->agreement($this->company, 'hr');
        $this->giveAccess($this->bob);
        $employee = $this->asCompany(fn () => Employee::factory()->status(Employee::STATUS_ACTIVE)->create(['start_date' => '2025-01-06', 'user_id' => $this->bob->id]));

        $events = $this->eventsFrom(fn () => $this->inCompany()->postJson("/api/employees/{$employee->id}/status", [
            'status' => 'ended', 'effective_from' => '2025-03-31', 'reason' => 'Left', 'remove_access' => true,
        ])->assertOk());

        $this->assertSame(['person.removed'], $events);
        $this->assertNotNull(ProductAccess::query()->where('company_user_id', $this->membershipId($this->bob))->value('revoked_at'));
    }

    public function test_a_changed_name_and_a_locked_account_are_announced(): void
    {
        $this->giveAccess($this->bob);

        [$updated] = $this->noticesFrom(fn () => $this->bob->update(['name' => 'Bob Renamed']));
        $this->assertSame(['person.updated', 'Bob Renamed'], [$updated->event, $updated->payload['data']['person']['name']]);
        $this->assertSame([], $this->eventsFrom(fn () => $this->bob->forceFill(['last_login_at' => now()])->save()));

        $staff = $this->staff();
        $reason = ['reason' => 'Reported by the company owner'];
        [$locked] = $this->noticesFrom(fn () => $this->actingAs($staff)->postJson("/api/platform/users/{$this->bob->id}/lock", $reason)->assertOk());
        $this->assertSame(['person.suspended', 'disabled'], [$locked->event, $locked->payload['data']['person']['status']]);
        $this->assertSame(['person.restored'], $this->eventsFrom(fn () => $this->actingAs($staff)->postJson("/api/platform/users/{$this->bob->id}/unlock", $reason)->assertOk()));
    }

    public function test_nothing_is_said_about_people_without_access_or_to_apps_without_an_address(): void
    {
        $this->assertSame([], $this->eventsFrom(fn () => $this->bob->update(['name' => 'No Ticketing'])));
        $this->assertSame([], $this->eventsFrom(fn () => $this->inCompany()->postJson('/api/users/'.$this->membershipId($this->bob).'/suspend')->assertOk()));

        DB::table('oauth_clients')->update(['notice_url' => null]);
        $this->assertSame([], $this->eventsFrom(fn () => $this->member->update(['name' => 'Nobody Listening'])));
    }

    public function test_recording_and_ending_agreements_is_announced_including_on_their_dates(): void
    {
        $company = Company::factory()->create(['name' => 'Added Ticketing']);
        $plan = BillingPlan::query()->create(['name' => 'Desk', 'product' => 'tickets', 'price_basis' => 'per_employee', 'price' => 3, 'currency' => 'USD', 'billing_period' => 'monthly']);
        $staff = $this->staff();
        $path = "/api/platform/companies/{$company->id}/subscriptions";
        $record = fn (string $starts) => $this->actingAs($staff)->postJson($path, ['billing_plan_id' => $plan->id, 'starts_on' => $starts, 'status' => 'active'])->assertCreated()->json('id');

        $this->assertSame(['subscription.started'], $this->eventsFrom(fn () => $record(now()->toDateString())));

        // A replacement ends the running agreement and records the next one: one notice.
        $next = null;
        $this->assertSame(['subscription.updated'], $this->eventsFrom(function () use ($record, &$next): void {
            $next = $record(now()->addMonth()->toDateString());
        }));

        // Short Teams ends it: dropped now, ended once the date has passed.
        $lastDay = now()->addMonth()->toDateString();
        $this->assertSame(['subscription.dropped'], $this->eventsFrom(fn () => $this->actingAs($staff)->postJson("{$path}/{$next}/end", ['ends_on' => $lastDay, 'reason' => 'Customer asked'])->assertOk()));
        $this->travel(40)->days();
        $this->assertSame(['subscription.ended'], $this->eventsFrom(fn () => $this->artisan('apps:check-subscriptions')->assertSuccessful()));
        $this->assertSame([], $this->eventsFrom(fn () => $this->artisan('apps:check-subscriptions')->assertSuccessful()));
    }

    public function test_an_agreement_that_starts_later_is_announced_when_it_starts(): void
    {
        $company = Company::factory()->create(['name' => 'Later Ticketing']);

        $this->assertSame(['subscription.updated'], $this->eventsFrom(fn () => $this->agreement($company, 'tickets', ['starts_on' => now()->addDays(10)->toDateString()])));
        $this->travel(11)->days();
        $this->assertSame(['subscription.started'], $this->eventsFrom(fn () => $this->artisan('apps:check-subscriptions')->assertSuccessful()));
    }

    public function test_suspending_a_company_stops_its_ticketing_until_restored(): void
    {
        $staff = $this->staff();
        $reason = ['reason' => 'Invoice unpaid for two months'];

        [$ended] = $this->noticesFrom(fn () => $this->actingAs($staff)->postJson("/api/platform/companies/{$this->company->id}/suspend", $reason)->assertOk());
        $this->assertSame(['subscription.ended', 'suspended'], [$ended->event, $ended->payload['data']['company']['status']]);
        $this->assertSame(['subscription.started'], $this->eventsFrom(fn () => $this->actingAs($staff)->postJson("/api/platform/companies/{$this->company->id}/reactivate", $reason)->assertOk()));
    }

    public function test_a_change_that_is_rolled_back_is_not_announced(): void
    {
        $events = $this->eventsFrom(function (): void {
            rescue(fn () => DB::transaction(function (): void {
                $this->giveAccess($this->bob);
                throw new RuntimeException('Something else failed.');
            }), report: false);
        });

        $this->assertSame([], $events);
    }

    public function test_a_problem_writing_a_notice_never_blocks_the_change(): void
    {
        Exceptions::fake();
        $this->mock(AppNotices::class)->shouldReceive('userChanged')->andThrow(new RuntimeException('No notice.'));

        $this->bob->update(['name' => 'Still Saved']);

        $this->assertSame('Still Saved', $this->bob->fresh()->name);
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_a_person_who_is_not_an_owner_is_marked_so(): void
    {
        $helen = $this->memberWithRole(Role::EMPLOYEE);

        [$added] = $this->noticesFrom(fn () => $this->giveAccess($helen));

        $this->assertFalse($added->payload['data']['person']['is_owner']);
    }
}
