<?php

namespace Tests\Feature\ShortApps;

use App\Models\PlatformActivity;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Short Teams registers another Short app (Short Ticketing) from the command line.
 */
class RegisterShortAppTest extends TestCase
{
    use RefreshDatabase;

    private const ADDRESS = 'https://tickets.example.test/auth/callback';

    /**
     * @return Collection<int, Client>
     */
    private function activeApps(): Collection
    {
        return Passport::client()->newQuery()->where('product', 'tickets')->where('revoked', false)->get();
    }

    public function test_ticketing_is_registered_once_with_both_ways_to_sign_in(): void
    {
        $this->artisan('platform:register-app', ['product' => 'tickets', '--redirect_uri' => [self::ADDRESS, 'http://localhost:3001/auth/callback']])
            ->expectsOutputToContain('Short Ticketing is registered.')
            ->expectsOutputToContain('Client secret:')
            ->assertSuccessful();

        $apps = $this->activeApps();
        $this->assertCount(1, $apps);
        /** @var Client $app */
        $app = $apps->first();
        $this->assertSame('Short Ticketing', $app->name);
        $this->assertSame([self::ADDRESS, 'http://localhost:3001/auth/callback'], $app->redirect_uris);
        $this->assertSame(['authorization_code', 'refresh_token', 'client_credentials'], $app->grant_types);
        $this->assertTrue($app->confidential());
        $this->assertTrue(PlatformActivity::query()->where('action', 'app.registered')->exists());

        $this->artisan('platform:register-app', ['product' => 'tickets', '--redirect_uri' => [self::ADDRESS]])
            ->expectsOutputToContain('already registered')
            ->assertFailed();
        $this->assertCount(1, $this->activeApps());
    }

    public function test_replacing_revokes_the_old_registration_and_its_sign_ins(): void
    {
        $this->artisan('platform:register-app', ['product' => 'tickets', '--redirect_uri' => [self::ADDRESS]])->assertSuccessful();
        $old = $this->activeApps()->first();
        Passport::token()->newQuery()->forceCreate(['id' => 'old-access', 'user_id' => null, 'client_id' => $old->id, 'scopes' => [], 'revoked' => false, 'expires_at' => now()->addHour()]);
        Passport::refreshToken()->newQuery()->forceCreate(['id' => 'old-refresh', 'access_token_id' => 'old-access', 'revoked' => false, 'expires_at' => now()->addMonth()]);

        $this->artisan('platform:register-app', ['product' => 'tickets', '--redirect_uri' => [self::ADDRESS], '--replace' => true])->assertSuccessful();

        $this->assertTrue($old->fresh()->revoked);
        $this->assertTrue((bool) Passport::token()->newQuery()->find('old-access')->revoked);
        $this->assertTrue((bool) Passport::refreshToken()->newQuery()->find('old-refresh')->revoked);
        $this->assertCount(1, $this->activeApps());
        $this->assertNotSame($old->id, $this->activeApps()->first()->id);
    }

    public function test_only_other_short_apps_with_proper_addresses_can_be_registered(): void
    {
        $this->artisan('platform:register-app', ['product' => 'hr', '--redirect_uri' => [self::ADDRESS]])->assertFailed();
        $this->artisan('platform:register-app', ['product' => 'tickets'])->assertFailed();
        $this->artisan('platform:register-app', ['product' => 'tickets', '--redirect_uri' => ['ftp://tickets.example.test/']])->assertFailed();
        $this->artisan('platform:register-app', ['product' => 'tickets', '--redirect_uri' => [self::ADDRESS.'#signed-in']])->assertFailed();

        $this->assertSame(0, Passport::client()->newQuery()->count());
    }
}
