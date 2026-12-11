<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateStaffUserTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Correct-Horse-42!';

    public function test_it_creates_a_staff_user_who_can_sign_in_to_the_staff_console(): void
    {
        $this->artisan('platform:create-staff', ['email' => 'omar@myhrms.test', 'name' => 'Omar Siddiqui', '--billing' => true])
            ->expectsQuestion('Password (at least 12 characters, letters, numbers and symbols)', self::PASSWORD)
            ->expectsQuestion('Repeat the password', self::PASSWORD)
            ->expectsOutputToContain('Staff user omar@myhrms.test created (ops, billing)')
            ->assertSuccessful();

        $user = User::query()->where('email', 'omar@myhrms.test')->firstOrFail();
        $this->assertSame(['ops', true], [$user->platform_role, $user->can_manage_billing]);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
        $this->assertDatabaseHas('platform_activity', ['action' => 'staff.created', 'target_user_id' => $user->id]);

        $this->postJson('/api/auth/login', ['email' => 'omar@myhrms.test', 'password' => self::PASSWORD, 'portal' => 'staff'])->assertOk();
    }

    public function test_it_refuses_weak_or_mismatched_passwords_and_bad_input(): void
    {
        $this->artisan('platform:create-staff', ['email' => 'a@myhrms.test', 'name' => 'A'])
            ->expectsQuestion('Password (at least 12 characters, letters, numbers and symbols)', 'short')
            ->assertFailed();

        $this->artisan('platform:create-staff', ['email' => 'a@myhrms.test', 'name' => 'A'])
            ->expectsQuestion('Password (at least 12 characters, letters, numbers and symbols)', self::PASSWORD)
            ->expectsQuestion('Repeat the password', 'Something-Else-42!')
            ->expectsOutputToContain('do not match')
            ->assertFailed();

        $this->artisan('platform:create-staff', ['email' => 'a@myhrms.test', 'name' => 'A', '--role' => 'support', '--billing' => true])
            ->expectsOutputToContain('Only ops staff can manage billing')
            ->assertFailed();

        $this->artisan('platform:create-staff', ['email' => 'not-an-email', 'name' => 'A'])->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_the_api_only_accepts_browser_calls_from_the_two_portals(): void
    {
        config(['cors.allowed_origins' => ['https://app.example.com', 'https://admin.example.com']]);

        foreach (['https://app.example.com', 'https://admin.example.com'] as $origin) {
            $this->withHeaders(['Origin' => $origin])->getJson('/api/auth/me')->assertHeader('Access-Control-Allow-Origin', $origin);
        }

        $this->withHeaders(['Origin' => 'https://evil.example.net'])->getJson('/api/auth/me')->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}
