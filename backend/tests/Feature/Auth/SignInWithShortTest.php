<?php

namespace Tests\Feature\Auth;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\ProductAccess;
use App\Models\User;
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
 * "Sign in with Short": a test app plays Short Ticketing and signs a person in through Short HR with the OAuth 2
 * authorization code flow and PKCE, and signs them out again.
 */
class SignInWithShortTest extends TestCase
{
    use InteractsWithCompany, RefreshDatabase;

    private const REDIRECT = 'https://tickets.example.test/auth/callback';

    private Client $client;

    private string $verifier;

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_file(Passport::keyPath('oauth-private.key'))) {
            $this->artisan('passport:keys');
        }

        $this->client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Short Ticketing', [self::REDIRECT]);
        $this->client->forceFill(['product' => 'tickets'])->save();
        $this->verifier = Str::random(64);

        // Northstar uses Ticketing (it started with it) and Sarah has been given access.
        $this->setUpCompany(['name' => 'Northstar Studio', 'started_with' => 'tickets']);
        $this->giveTicketing($this->member);
    }

    private function giveTicketing(User $user, ?Company $company = null): ProductAccess
    {
        $company ??= $this->company;
        $membership = CompanyUser::query()->where('company_id', $company->id)->where('user_id', $user->id)->firstOrFail();

        return ProductAccess::query()->create(['company_id' => $company->id, 'company_user_id' => $membership->id, 'product' => 'tickets', 'granted_by' => $user->id]);
    }

    private function challenge(): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $this->verifier, true)), '+/', '-_'), '=');
    }

    private function authorize(?User $user = null, array $overrides = []): TestResponse
    {
        return $this->actingAs($user ?? $this->member)->postJson('/api/oauth/authorize', $this->authorizeParams($overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function authorizeParams(array $overrides = []): array
    {
        return [
            'response_type' => 'code',
            'client_id' => $this->client->id,
            'redirect_uri' => self::REDIRECT,
            'state' => 'state-123',
            'scope' => 'openid profile email',
            'code_challenge' => $this->challenge(),
            'code_challenge_method' => 'S256',
            ...$overrides,
        ];
    }

    private function codeFrom(TestResponse $response): string
    {
        parse_str((string) parse_url($response->json('redirect_to'), PHP_URL_QUERY), $query);

        return $query['code'];
    }

    /**
     * The app's server exchanges the code, as a form post like any OAuth client.
     */
    private function exchange(string $code, ?string $verifier = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withoutToken()->post('/api/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->client->id,
            'client_secret' => $this->client->plainSecret,
            'redirect_uri' => self::REDIRECT,
            'code_verifier' => $verifier ?? $this->verifier,
            'code' => $code,
        ], ['Accept' => 'application/json']);
    }

    private function signInToApp(): TestResponse
    {
        return $this->exchange($this->codeFrom($this->authorize()->assertOk()))->assertOk();
    }

    private function renew(string $refreshToken): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withoutToken()->post('/api/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $this->client->id,
            'client_secret' => $this->client->plainSecret,
        ], ['Accept' => 'application/json']);
    }

    private function userInfo(string $accessToken): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($accessToken)->getJson('/api/oauth/userinfo');
    }

    /**
     * The app's server revokes a token when the person signs out there.
     *
     * @param  array<string, mixed>  $params
     */
    private function revoke(array $params): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withoutToken()->post('/api/oauth/revoke', [
            'client_id' => $this->client->id,
            'client_secret' => $this->client->plainSecret,
            ...$params,
        ], ['Accept' => 'application/json']);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function signOutReturn(array $params): TestResponse
    {
        return $this->getJson('/api/oauth/sign-out-return?'.http_build_query(['client_id' => $this->client->id, ...$params]));
    }

    public function test_an_app_signs_a_person_in_and_learns_who_they_are_and_where_they_use_ticketing(): void
    {
        // Lahore Labs has Ticketing, but Sarah was not given access; Short HR Co has no Ticketing at all.
        $lahore = Company::factory()->create(['name' => 'Lahore Labs', 'started_with' => 'tickets']);
        $this->addMember($lahore, $this->member);
        $hrOnly = Company::factory()->create(['name' => 'Short HR Co']);
        $this->addMember($hrOnly, $this->member);
        $this->giveTicketing($this->member, $hrOnly);

        $authorized = $this->authorize()->assertOk()->assertJsonPath('app', 'Short Ticketing');
        $this->assertStringStartsWith(self::REDIRECT.'?code=', $authorized->json('redirect_to'));
        $this->assertStringContainsString('state=state-123', $authorized->json('redirect_to'));

        $tokens = $this->exchange($this->codeFrom($authorized))->assertOk()->assertJsonPath('token_type', 'Bearer');
        $this->assertNotEmpty($tokens->json('refresh_token'));
        $this->assertLessThanOrEqual(3600, $tokens->json('expires_in'));

        $this->app['auth']->forgetGuards();
        $this->withToken($tokens->json('access_token'))->getJson('/api/oauth/userinfo')->assertOk()->assertExactJson([
            'sub' => $this->member->id,
            'name' => $this->member->name,
            'email' => $this->member->email,
            'email_verified' => $this->member->email_verified_at !== null,
            'companies' => [['id' => $this->company->id, 'name' => 'Northstar Studio', 'country_code' => $this->company->country_code]],
        ]);
    }

    public function test_only_registered_return_addresses_are_used_and_errors_are_never_sent_to_the_app(): void
    {
        $this->authorize(overrides: ['redirect_uri' => 'https://evil.example/steal'])->assertStatus(400)->assertJsonMissingPath('redirect_to');
        $this->authorize(overrides: ['client_id' => (string) Str::uuid()])->assertStatus(400)->assertJsonPath('code', 'OAUTH_INVALID_CLIENT');
        $this->authorize(overrides: ['scope' => 'payroll'])->assertStatus(400)->assertJsonPath('code', 'OAUTH_INVALID_SCOPE');

        $this->client->forceFill(['revoked' => true])->save();
        Once::flush(); // Passport remembers the app for the rest of a request; a new request looks it up again.
        $this->authorize()->assertStatus(400)->assertJsonPath('code', 'OAUTH_INVALID_CLIENT');
    }

    public function test_pkce_is_required(): void
    {
        $this->authorize(overrides: ['code_challenge' => null])->assertJsonValidationErrors('code_challenge');
        $this->authorize(overrides: ['code_challenge_method' => 'plain'])->assertJsonValidationErrors('code_challenge_method');
    }

    public function test_a_code_needs_the_matching_verifier_and_works_once(): void
    {
        $code = $this->codeFrom($this->authorize()->assertOk());

        $this->exchange($code, Str::random(64))->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
        $this->exchange($code)->assertOk();
        $this->exchange($code)->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    }

    public function test_only_a_signed_in_company_user_can_approve(): void
    {
        $this->postJson('/api/oauth/authorize', ['response_type' => 'code'])->assertUnauthorized();

        $staff = User::factory()->operations()->create();
        $this->authorize($staff)->assertForbidden()->assertJsonPath('code', 'USE_STAFF_CONSOLE');
    }

    public function test_user_info_needs_a_valid_token_and_an_active_account(): void
    {
        $this->getJson('/api/oauth/userinfo')->assertUnauthorized()->assertJsonPath('code', 'INVALID_TOKEN');

        // A Short HR session token is not a Short app token.
        $session = $this->member->createToken('web')->plainTextToken;
        $this->withToken($session)->getJson('/api/oauth/userinfo')->assertUnauthorized();

        $token = $this->exchange($this->codeFrom($this->authorize()))->json('access_token');
        $this->member->forceFill(['status' => User::STATUS_DISABLED])->save();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/oauth/userinfo')->assertUnauthorized()->assertJsonPath('code', 'ACCOUNT_DISABLED');

        $this->member->forceFill(['status' => User::STATUS_ACTIVE])->save();
        Passport::token()->newQuery()->update(['revoked' => true]);
        $this->withToken($token)->getJson('/api/oauth/userinfo')->assertUnauthorized()->assertJsonPath('code', 'INVALID_TOKEN');
    }

    public function test_companies_follow_current_access_and_tokens_can_be_renewed(): void
    {
        $tokens = $this->exchange($this->codeFrom($this->authorize()))->assertOk();

        ProductAccess::query()->update(['revoked_at' => now()]);
        $this->app['auth']->forgetGuards();
        $this->withToken($tokens->json('access_token'))->getJson('/api/oauth/userinfo')->assertOk()->assertJsonPath('companies', []);

        $renewed = $this->renew($tokens->json('refresh_token'))->assertOk();
        $this->assertNotSame($tokens->json('access_token'), $renewed->json('access_token'));
    }

    public function test_signing_out_of_the_app_ends_the_shared_short_sign_in(): void
    {
        // Sarah is signed in to Short HR in her browser and signs in to the app with it.
        $session = $this->member->createToken('web')->plainTextToken;
        $authorized = $this->withToken($session)->postJson('/api/oauth/authorize', $this->authorizeParams())->assertOk();
        $tokens = $this->exchange($this->codeFrom($authorized))->assertOk();

        // She signs out of the app: its server revokes its sign-in...
        $this->revoke(['token' => $tokens->json('refresh_token'), 'token_type_hint' => 'refresh_token'])->assertOk()->assertExactJson([]);
        $this->userInfo($tokens->json('access_token'))->assertUnauthorized();
        $this->renew($tokens->json('refresh_token'))->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        // ...then sends her browser to Short HR's sign-out page, which ends the Short HR sign-in and sends her back.
        $this->app['auth']->forgetGuards();
        $this->withToken($session)->signOutReturn(['post_logout_redirect_uri' => 'https://tickets.example.test/signed-out', 'state' => 'bye'])
            ->assertOk()->assertExactJson(['redirect_to' => 'https://tickets.example.test/signed-out?state=bye', 'app' => 'Short Ticketing']);
        $this->withToken($session)->postJson('/api/auth/logout')->assertOk();

        // Signing in to any Short app now starts with a fresh Short sign-in.
        $this->app['auth']->forgetGuards();
        $this->withToken($session)->getJson('/api/auth/me')->assertUnauthorized();
        $this->withToken($session)->postJson('/api/oauth/authorize', $this->authorizeParams())->assertUnauthorized();
    }

    public function test_revoking_ends_only_that_sign_in(): void
    {
        $laptop = $this->signInToApp();
        $phone = $this->signInToApp();

        // An access token works as well as a refresh token: either ends the whole sign-in.
        $this->revoke(['token' => $laptop->json('access_token'), 'token_type_hint' => 'access_token'])->assertOk();
        $this->userInfo($laptop->json('access_token'))->assertUnauthorized();
        $this->renew($laptop->json('refresh_token'))->assertStatus(400);

        $this->userInfo($phone->json('access_token'))->assertOk();
        $this->renew($phone->json('refresh_token'))->assertOk();
    }

    public function test_only_the_app_itself_can_revoke_its_tokens(): void
    {
        $tokens = $this->signInToApp();

        $this->revoke(['client_secret' => 'wrong', 'token' => $tokens->json('refresh_token')])->assertUnauthorized()->assertJsonPath('error', 'invalid_client');
        $this->revoke(['token' => ''])->assertStatus(400)->assertJsonPath('error', 'invalid_request');
        $this->revoke(['token' => 'not-a-token'])->assertOk();

        // Another Short app cannot end this app's sign-in, and is not told whether the token exists.
        $other = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Other app', ['https://other.example.test/callback']);
        $this->revoke(['client_id' => $other->id, 'client_secret' => $other->plainSecret, 'token' => $tokens->json('refresh_token')])->assertOk();
        $this->revoke(['client_id' => $other->id, 'client_secret' => $other->plainSecret, 'token' => $tokens->json('access_token')])->assertOk();
        $this->userInfo($tokens->json('access_token'))->assertOk();

        // The app may also send its id and secret with HTTP Basic.
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->withBasicAuth($this->client->id, $this->client->plainSecret)
            ->post('/api/oauth/revoke', ['token' => $tokens->json('refresh_token')], ['Accept' => 'application/json'])->assertOk();
        $this->userInfo($tokens->json('access_token'))->assertUnauthorized();
    }

    public function test_the_sign_out_page_only_sends_people_back_to_the_apps_own_site(): void
    {
        $this->signOutReturn(['post_logout_redirect_uri' => 'https://tickets.example.test/?from=short', 'state' => 'a b'])
            ->assertOk()->assertJsonPath('redirect_to', 'https://tickets.example.test/?from=short&state=a+b');
        $this->signOutReturn(['post_logout_redirect_uri' => 'https://tickets.example.test/signed-out'])
            ->assertOk()->assertJsonPath('redirect_to', 'https://tickets.example.test/signed-out');

        $elsewhere = [
            'https://evil.example/signed-out',
            'https://tickets.example.test.evil.example/',
            'https://tickets.example.test@evil.example/',
            'http://tickets.example.test/signed-out',
            'https://tickets.example.test:8443/',
            'https://tickets.example.test/#signed-out',
            '//tickets.example.test/',
            'javascript:alert(1)',
        ];
        foreach ($elsewhere as $address) {
            $this->signOutReturn(['post_logout_redirect_uri' => $address])->assertStatus(400)->assertJsonPath('code', 'UNKNOWN_SIGN_OUT_RETURN');
        }

        $this->signOutReturn(['client_id' => (string) Str::uuid(), 'post_logout_redirect_uri' => 'https://tickets.example.test/'])->assertStatus(400);
        $this->signOutReturn(['client_id' => 'not-an-app', 'post_logout_redirect_uri' => 'https://tickets.example.test/'])->assertStatus(400);

        $this->client->forceFill(['revoked' => true])->save();
        Once::flush();
        $this->signOutReturn(['post_logout_redirect_uri' => 'https://tickets.example.test/'])->assertStatus(400);
    }
}
