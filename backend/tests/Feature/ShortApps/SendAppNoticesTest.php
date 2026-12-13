<?php

namespace Tests\Feature\ShortApps;

use App\Models\AppNotice;
use App\Models\ShortApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithCompany;
use Tests\Concerns\InteractsWithShortApps;
use Tests\TestCase;

/**
 * Delivering change notices: a test receiver gets signed requests, and failed deliveries are retried.
 */
class SendAppNoticesTest extends TestCase
{
    use InteractsWithCompany, InteractsWithShortApps, RefreshDatabase;

    private ShortApp $ticketing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ticketing = $this->registerTicketingForNotices();
        $this->setUpCompany(['name' => 'Northstar Studio', 'started_with' => 'tickets']);
        AppNotice::query()->delete();
        $this->giveAccess($this->member);
    }

    private function send(): void
    {
        $this->artisan('apps:send-notices')->assertSuccessful();
    }

    private function notice(): AppNotice
    {
        return AppNotice::query()->orderBy('id')->firstOrFail();
    }

    public function test_a_notice_arrives_signed_and_only_once(): void
    {
        Http::fake(['tickets.example.test/*' => Http::response('', 204)]);

        $this->send();
        $this->send();

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $id = $request->header('webhook-id')[0];
            $expected = 'v1,'.base64_encode(hash_hmac('sha256', $id.'.'.$request->header('webhook-timestamp')[0].'.'.$request->body(), str_repeat('k', 32), true));

            return $request->url() === 'https://tickets.example.test/short/notices'
                && $request->header('webhook-signature')[0] === $expected
                && $request['id'] === $id
                && $request['event'] === 'person.added'
                && $request['data']['person']['email'] === $this->member->email;
        });

        $notice = $this->notice();
        $this->assertSame([AppNotice::DELIVERED, 1, 204], [$notice->status, $notice->attempts, $notice->last_status]);
        $this->assertNotNull($notice->delivered_at);
    }

    public function test_a_failed_delivery_is_retried_later_and_given_up_after_the_last_attempt(): void
    {
        Http::fake(['*' => Http::response('down', 500)]);

        $this->send();
        $this->send(); // not due yet

        Http::assertSentCount(1);
        $notice = $this->notice();
        $this->assertSame([AppNotice::PENDING, 1, 500, 'The app answered 500.'], [$notice->status, $notice->attempts, $notice->last_status, $notice->last_error]);
        $this->assertEqualsWithDelta(60, now()->diffInSeconds($notice->next_attempt_at), 5);

        for ($attempt = 2; $attempt <= 9; $attempt++) {
            $this->travel(25)->hours();
            $this->send();
        }

        $notice->refresh();
        $this->assertSame([AppNotice::FAILED, 9, null], [$notice->status, $notice->attempts, $notice->next_attempt_at]);
        $this->travel(25)->hours();
        $this->send();
        Http::assertSentCount(9);
    }

    public function test_a_later_notice_about_the_same_person_waits_for_the_earlier_one(): void
    {
        Http::fakeSequence()->push('busy', 503)->push('', 200)->push('', 200);
        $this->member->update(['name' => 'Sarah Renamed']);

        $this->send();
        Http::assertSentCount(1); // the rename waits behind the failed "added"

        $this->travel(2)->minutes();
        $this->send();

        Http::assertSentCount(3);
        $this->assertSame(
            ['person.added', 'person.added', 'person.updated'],
            Http::recorded()->map(fn (array $pair): string => $pair[0]['event'])->all(),
        );
        $this->assertSame(0, AppNotice::query()->where('status', AppNotice::PENDING)->count());
    }

    public function test_an_app_that_does_not_answer_is_tried_once_per_run(): void
    {
        Http::fake(['*' => Http::failedConnection()]);
        $bob = $this->addMember($this->company);
        $this->giveAccess($bob);

        $this->send();

        $this->assertSame([1, 0], AppNotice::query()->orderBy('id')->pluck('attempts')->all());
        $this->assertNull($this->notice()->last_status);
        $this->assertNotNull($this->notice()->last_error);
    }

    public function test_the_address_and_key_are_set_from_the_command_line_and_notices_can_be_stopped(): void
    {
        $this->artisan('platform:app-notices', ['product' => 'tickets', 'url' => 'https://tickets.example.test/new-address'])
            ->expectsOutputToContain('Signing key: whsec_')
            ->assertSuccessful();
        $this->assertSame('https://tickets.example.test/new-address', $this->ticketing->fresh()->notice_url);
        $this->assertStringStartsWith('whsec_', $this->ticketing->fresh()->notice_secret);
        $this->assertStringNotContainsString('whsec_', (string) $this->ticketing->fresh()->getRawOriginal('notice_secret'));

        $this->artisan('platform:app-notices', ['product' => 'tickets', 'url' => 'not-an-address'])->assertFailed();
        $this->artisan('platform:app-notices', ['product' => 'messages', 'url' => 'https://x.example.test'])->assertFailed();

        Http::fake();
        $this->artisan('platform:app-notices', ['product' => 'tickets', '--off' => true])->assertSuccessful();
        $this->send();

        Http::assertNothingSent();
        $this->assertSame(AppNotice::FAILED, $this->notice()->status);
    }
}
