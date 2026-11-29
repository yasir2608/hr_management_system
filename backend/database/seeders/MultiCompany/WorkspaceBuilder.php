<?php

namespace Database\Seeders\MultiCompany;

use App\Access\StarterRoles;
use App\Actions\CreateCompany;
use App\Models\CompanyNotificationSetting;
use App\Models\CompanyPayrollCountry;
use App\Models\CompanyPreference;
use App\Models\CompanySetting;
use App\Models\CompanySsoSetting;
use App\Models\CompanyUser;
use App\Models\ContractorField;
use App\Models\Department;
use App\Models\Location;
use App\Models\OnboardingTemplate;
use App\Models\PayrollGroup;
use App\Models\PayrollSetting;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\Team;
use App\Models\User;
use App\Onboarding\DefaultTemplate;
use App\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * The company itself: account, regional settings, preferences, structure (locations,
 * departments, teams), payroll setup, roles, and the people who can sign in.
 */
final class WorkspaceBuilder
{
    private ?string $passwordHash = null;

    /**
     * @param  array<string, mixed>  $spec
     */
    public function build(array $spec): SeedContext
    {
        $owner = collect($spec['people'])->first(fn (array $person): bool => in_array('owner', (array) ($person[13]['login'] ?? []), true))
            ?? throw new RuntimeException("{$spec['name']}: the first owner must be an employee.");

        ['company' => $company] = app(CreateCompany::class)->handle([
            'name' => $spec['name'],
            'legal_name' => $spec['legal_name'],
            'country_code' => $spec['country'],
            'contact_email' => $spec['contact_email'],
            'phone' => $spec['phone'],
        ], ['name' => "{$owner[1]} {$owner[2]}", 'email' => self::loginEmail($spec, $owner), 'password' => SeedContext::PASSWORD]);

        [$line1, $city, $region, $postal] = $spec['address'];
        $company->forceFill([
            'address_line1' => $line1, 'city' => $city, 'region' => $region, 'postal_code' => $postal,
            'require_mfa' => $spec['require_mfa'] ?? false,
        ])->save();

        // The CompanyCreated listeners do this too; repeating it keeps the seeder independent of event discovery.
        StarterRoles::createFor($company);

        $context = new SeedContext($company, $spec);

        app(CurrentCompany::class)->runAs($company, function () use ($context): void {
            if (! OnboardingTemplate::query()->exists()) {
                DefaultTemplate::createFor($context->company);
            }

            $this->settings($context);
            $this->structure($context);
            $this->payrollSetup($context);
            $this->customRoles($context);
            $this->members($context);
        });

        return $context;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  array<int, mixed>  $person
     */
    public static function loginEmail(array $spec, array $person): string
    {
        return $person[13]['email'] ?? strtolower(str_replace([' ', "'"], ['', ''], "{$person[1]}.{$person[2]}")).'@'.$spec['domain'];
    }

    private function settings(SeedContext $context): void
    {
        $spec = $context->spec;
        $settings = $spec['settings'];

        CompanySetting::query()->create([
            'timezone' => $settings['timezone'], 'currency_code' => $settings['currency'], 'work_days' => $settings['work_days'],
            'week_start_day' => $settings['week_start_day'] ?? 1, 'date_format' => $settings['date_format'] ?? null, 'locale' => 'en',
        ]);

        if (isset($spec['preferences'])) {
            CompanyPreference::query()->create($spec['preferences']);
        } else {
            // The owner chose "set up later": the setup checklist still shows preferences as open.
            CompanyPreference::query()->create(['skipped_at' => now()->subDays(3)]);
        }

        CompanyNotificationSetting::query()->create($spec['notifications'] ?? []);

        if (isset($spec['sso'])) {
            CompanySsoSetting::query()->forceCreate(['company_id' => $context->company->id, ...$spec['sso']]);
        }

        foreach ($spec['contractor_fields'] ?? [] as $position => [$key, $label, $type, $options, $required]) {
            ContractorField::query()->create(['key' => $key, 'label' => $label, 'type' => $type, 'options' => $options, 'is_required' => $required, 'position' => $position]);
        }
    }

    private function structure(SeedContext $context): void
    {
        foreach ($context->spec['locations'] as $code => $location) {
            [$name, $country, $city, $region, $timezone, $geo, $address, $postal] = $location;
            $context->locations[$code] = Location::query()->create([
                'code' => $code, 'name' => $name, 'country_code' => $country, 'city' => $city, 'region' => $region, 'timezone' => $timezone,
                'address_line1' => $address, 'postal_code' => $postal,
                'latitude' => $geo[0] ?? null, 'longitude' => $geo[1] ?? null, 'clock_radius_m' => $geo[2] ?? null,
                'is_active' => $location[8] ?? true,
            ]);
        }

        // Parents are listed before their sub-departments.
        foreach ($context->spec['departments'] as $name => [$code, $parent]) {
            $context->departments[$name] = Department::query()->create([
                'name' => $name, 'code' => $code, 'parent_id' => $parent === null ? null : $context->departments[$parent]->id,
            ]);
        }

        foreach ($context->spec['teams'] ?? [] as $name => $department) {
            $context->teams[$name] = Team::query()->create(['name' => $name, 'department_id' => $context->departments[$department]->id]);
        }
    }

    private function payrollSetup(SeedContext $context): void
    {
        $payroll = $context->spec['payroll'] ?? null;

        foreach ($payroll['countries'] ?? [$context->spec['country']] as $country) {
            CompanyPayrollCountry::query()->create(['country_code' => $country, 'is_primary' => $country === ($payroll['primary'] ?? $context->spec['country'])]);
        }

        foreach ($payroll['settings'] ?? [] as $country => $setting) {
            PayrollSetting::query()->create(['country_code' => $country, ...$setting]);
        }

        foreach ($payroll['groups'] ?? [] as $group) {
            $context->payrollGroups[$group['name']] = PayrollGroup::query()->create($group);
        }
    }

    private function customRoles(SeedContext $context): void
    {
        foreach ($context->spec['roles'] ?? [] as $key => [$name, $description, $permissions]) {
            Role::query()->create(['key' => $key, 'name' => $name, 'description' => $description, 'is_system' => false])
                ->syncPermissionKeys($permissions);
        }
    }

    /**
     * Logins for employees who sign in, plus members without an employee record (e.g. an outside accountant).
     */
    private function members(SeedContext $context): void
    {
        $owner = User::query()->where('email', self::loginEmail($context->spec, collect($context->spec['people'])
            ->first(fn (array $person): bool => in_array('owner', (array) ($person[13]['login'] ?? []), true))))->firstOrFail();

        foreach ($context->spec['people'] as $person) {
            $roles = $person[13]['login'] ?? null;
            if ($roles === null) {
                continue;
            }

            $email = self::loginEmail($context->spec, $person);
            $user = $this->user($email, "{$person[1]} {$person[2]}", $person[13]['user'] ?? []);
            $context->logins[$person[0]] = $email;
            // `true` = a plain login; the employee role is given with the other people roles (PeopleBuilder).
            $this->membership($context, $user, $roles === true ? [] : (array) $roles, $person[13]['membership'] ?? CompanyUser::STATUS_ACTIVE, SeedContext::date($person[11]), $owner);
        }

        foreach ($context->spec['members'] ?? [] as $member) {
            $user = $this->user($member['email'], $member['name'], $member['user'] ?? []);
            $this->membership($context, $user, $member['roles'], $member['status'] ?? CompanyUser::STATUS_ACTIVE, SeedContext::date($member['joined'] ?? '-1 year'), $owner);
        }
    }

    /**
     * @param  array<string, mixed>  $extra  user columns (mfa_enabled, status, ...)
     */
    private function user(string $email, string $name, array $extra): User
    {
        $this->passwordHash ??= Hash::make(SeedContext::PASSWORD);
        $user = User::query()->firstOrNew(['email' => $email]);

        if (! $user->exists) {
            $user->forceFill([
                'name' => $name, 'password' => $this->passwordHash, 'status' => User::STATUS_ACTIVE,
                'email_verified_at' => now()->subMonths(2), 'last_login_at' => now()->subDays(SeedContext::pick($email, 9) + 1),
                ...$extra,
            ])->save();
        }

        return $user;
    }

    /**
     * @param  list<string>  $roles
     */
    private function membership(SeedContext $context, User $user, array $roles, string $status, string $joined, User $owner): void
    {
        $membership = CompanyUser::query()->firstOrNew(['company_id' => $context->company->id, 'user_id' => $user->id]);
        $membership->forceFill([
            'status' => $status,
            'joined_at' => $joined.' 09:00:00',
            'suspended_at' => $status === CompanyUser::STATUS_SUSPENDED ? now()->subDays(12) : null,
        ])->save();

        $context->users[$user->email] = $user;
        $context->memberships[$user->email] = $membership;

        foreach ($roles as $role) {
            // Managers get the manager role over their own reporting line once the employees exist (PeopleBuilder).
            if ($role !== Role::MANAGER) {
                StarterRoles::assign($membership, $role, $owner->id === $user->id ? null : $owner->id, RoleAssignment::SCOPE_COMPANY);
            }
        }
    }
}
