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
 * authorization code flow and PKCE.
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
        return $this->actingAs($user ?? $this->member)->postJson('/api/oauth/authorize', [
            'response_type' => 'code',
            'client_id' => $this->client->id,
            'redirect_uri' => self::REDIRECT,
            'state' => 'state-123',
            'scope' => 'openid profile email',
            'code_challenge' => $this->challenge(),
            'code_challenge_method' => 'S256',
            ...$overrides,
        ]);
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

        return $this->post('/api/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->client->id,
            'client_secret' => $this->client->plainSecret,
            'redirect_uri' => self::REDIRECT,
            'code_verifier' => $verifier ?? $this->verifier,
            'code' => $code,
        ], ['Accept' => 'application/json']);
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

        $renewed = $this->post('/api/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $tokens->json('refresh_token'),
            'client_id' => $this->client->id,
            'client_secret' => $this->client->plainSecret,
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertNotSame($tokens->json('access_token'), $renewed->json('access_token'));
    }
}
