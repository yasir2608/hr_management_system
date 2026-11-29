<?php

namespace App\Approvals;

use App\Models\CompanyUser;
use App\Models\Employee;
use App\Models\Role;
use App\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approval chains a company sets for its own requests (shift changes, working hours changes).
 *
 * A chain is an ordered list of steps; each step is one of:
 * - "manager": the employee's manager
 * - "second_manager": the manager's manager
 * - "role:<role key>": anyone holding that role (e.g. role:hr_admin)
 * - "user:<user id>": one named person
 *
 * An empty chain means the request is approved straight away. Steps without anyone to ask
 * (no manager, say) are skipped, and nobody approves their own request.
 */
class ApprovalChain
{
    public const MAX_STEPS = 5;

    /**
     * Presets the settings screen offers before a custom chain.
     *
     * @var array<string, list<string>>
     */
    public const PRESETS = [
        'none' => [],
        'manager' => ['manager'],
        'hr' => ['role:hr_admin'],
        'manager_then_hr' => ['manager', 'role:hr_admin'],
    ];

    /**
     * Checks a chain sent from the settings screen and returns it cleaned up.
     *
     * @return list<string>
     */
    public static function validated(mixed $steps, string $field): array
    {
        if (! is_array($steps) || ! array_is_list($steps)) {
            throw ValidationException::withMessages([$field => 'Choose who approves, in order.']);
        }

        if (count($steps) > self::MAX_STEPS) {
            throw ValidationException::withMessages([$field => 'An approval chain can have up to '.self::MAX_STEPS.' steps.']);
        }

        $companyId = app(CurrentCompany::class)->id();
        $roles = Role::query()->pluck('key')->all();

        foreach ($steps as $index => $step) {
            $valid = is_string($step) && match (true) {
                in_array($step, ['manager', 'second_manager'], true) => true,
                str_starts_with($step, 'role:') => in_array(substr($step, 5), $roles, true),
                str_starts_with($step, 'user:') => CompanyUser::query()->where('company_id', $companyId)->where('user_id', substr($step, 5))
                    ->where('status', CompanyUser::STATUS_ACTIVE)->exists(),
                default => false,
            };

            if (! $valid) {
                throw ValidationException::withMessages(["{$field}.{$index}" => 'Step '.($index + 1).' is not a manager, a role or a person of this company.']);
            }
        }

        if (count($steps) !== count(array_unique($steps))) {
            throw ValidationException::withMessages([$field => 'Each approver can appear only once in the chain.']);
        }

        return array_values($steps);
    }

    /**
     * Turns a company chain into the approval engine's form ("manager", "role:x" or a user id).
     *
     * @param  list<string>  $steps
     * @return list<string>
     */
    public static function forEngine(array $steps, Employee $employee): array
    {
        $active = self::activeMembers();
        $held = self::heldRoles();

        return collect($steps)->map(fn (string $step): ?string => match (true) {
            // A named person who no longer has access is skipped.
            str_starts_with($step, 'user:') => in_array(substr($step, 5), $active, true) ? $step : null,
            // A role nobody holds would leave the request stuck: HR administrators take the step.
            str_starts_with($step, 'role:') => in_array(substr($step, 5), $held, true) ? $step : 'role:hr_admin',
            default => $step,
        })->filter()->values()->all();
    }

    /**
     * Problems with a chain the settings page shows: people without access, roles nobody holds.
     *
     * @param  list<string>  $steps
     * @return list<string>
     */
    public static function warnings(array $steps): array
    {
        $active = self::activeMembers();
        $held = self::heldRoles();
        $roles = Role::query()->pluck('name', 'key');

        return collect($steps)->map(fn (string $step, int $index): ?string => match (true) {
            str_starts_with($step, 'user:') && ! in_array(substr($step, 5), $active, true) => 'Step '.($index + 1).': this person no longer has access, so the step is skipped.',
            str_starts_with($step, 'role:') && ! in_array(substr($step, 5), $held, true) => 'Step '.($index + 1).': nobody holds the role '.($roles[substr($step, 5)] ?? substr($step, 5)).', so HR administrators take this step.',
            default => null,
        })->filter()->values()->all();
    }

    /**
     * @return list<string> user ids of active members
     */
    private static function activeMembers(): array
    {
        return CompanyUser::query()->where('company_id', app(CurrentCompany::class)->id())->where('status', CompanyUser::STATUS_ACTIVE)->pluck('user_id')->all();
    }

    /**
     * @return list<string> role keys held by at least one active member
     */
    private static function heldRoles(): array
    {
        return DB::table('role_assignments')
            ->join('company_users', 'company_users.id', '=', 'role_assignments.company_user_id')
            ->join('roles', 'roles.id', '=', 'role_assignments.role_id')
            ->where('company_users.company_id', app(CurrentCompany::class)->id())->where('company_users.status', CompanyUser::STATUS_ACTIVE)
            ->whereNull('role_assignments.revoked_at')
            ->distinct()->pluck('roles.key')->all();
    }

    /**
     * The chain as words, e.g. "Manager, then HR administrator".
     *
     * @param  list<string>  $steps
     */
    public static function describe(array $steps): string
    {
        if ($steps === []) {
            return 'No approval needed';
        }

        $roles = Role::query()->pluck('name', 'key');
        $people = CompanyUser::query()->with('user:id,name')->whereIn('user_id', collect($steps)->filter(fn (string $step): bool => str_starts_with($step, 'user:'))->map(fn (string $step): string => substr($step, 5)))
            ->get()->mapWithKeys(fn (CompanyUser $member): array => [$member->user_id => $member->user?->name]);

        return collect($steps)->map(fn (string $step): string => match (true) {
            $step === 'manager' => 'Manager',
            $step === 'second_manager' => 'Manager’s manager',
            str_starts_with($step, 'role:') => (string) ($roles[substr($step, 5)] ?? substr($step, 5)),
            str_starts_with($step, 'user:') => (string) ($people[substr($step, 5)] ?? 'A removed person'),
            default => $step,
        })->implode(', then ');
    }

    /**
     * What a chain step can be, for the settings screen.
     *
     * @return array{roles: list<array{key: string, name: string}>, people: list<array{id: string, name: string}>}
     */
    public static function options(): array
    {
        $companyId = app(CurrentCompany::class)->id();

        return [
            'roles' => Role::query()->orderBy('name')->get(['key', 'name'])->map(fn (Role $role): array => ['key' => $role->key, 'name' => $role->name])->values()->all(),
            'people' => CompanyUser::query()->with('user:id,name')->where('company_id', $companyId)->where('status', CompanyUser::STATUS_ACTIVE)->get()
                ->filter(fn (CompanyUser $member): bool => $member->user !== null)
                ->map(fn (CompanyUser $member): array => ['id' => $member->user_id, 'name' => $member->user->name])
                ->sortBy('name')->values()->all(),
        ];
    }
}
