<?php

namespace Database\Seeders\MultiCompany;

use App\Company\WorkCalendar;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\Location;
use App\Models\PayrollGroup;
use App\Models\ShiftRotation;
use App\Models\Team;
use App\Models\User;
use App\Models\WorkShift;
use Closure;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Everything one company's seeding steps share: the company, its definition, and the rows
 * created so far, looked up by the keys the company definition uses (employee number,
 * location code, department name, leave type code, shift name, email).
 */
final class SeedContext
{
    public const PASSWORD = 'password';

    /** @var array<string, Location> by code */
    public array $locations = [];

    /** @var array<string, Department> by name */
    public array $departments = [];

    /** @var array<string, Team> by name */
    public array $teams = [];

    /** @var array<string, User> by email */
    public array $users = [];

    /** @var array<string, CompanyUser> by email */
    public array $memberships = [];

    /** @var array<string, Employee> by employee number */
    public array $employees = [];

    /** @var array<string, string> employee number => login email */
    public array $logins = [];

    /** @var array<string, LeaveType> by code */
    public array $leaveTypes = [];

    /** @var array<string, PayrollGroup> by name */
    public array $payrollGroups = [];

    /** @var array<string, WorkShift> by name */
    public array $shifts = [];

    /** @var array<string, ShiftRotation> by name */
    public array $rotations = [];

    /**
     * @param  array<string, mixed>  $spec  the company definition
     */
    public function __construct(public Company $company, public array $spec) {}

    public function timezone(): string
    {
        return $this->spec['settings']['timezone'];
    }

    public function domain(): string
    {
        return $this->spec['domain'];
    }

    public function employee(string $number): Employee
    {
        return $this->employees[$number] ?? throw new RuntimeException("{$this->company->name}: no employee {$number}.");
    }

    public function user(string $email): User
    {
        return $this->users[$email] ?? throw new RuntimeException("{$this->company->name}: no user {$email}.");
    }

    /**
     * The login of an employee, if they have one.
     */
    public function userOf(string $number): ?User
    {
        $email = $this->logins[$number] ?? null;

        return $email === null ? null : $this->users[$email];
    }

    /**
     * The first member holding a role (other than the people given).
     *
     * @param  list<string|null>  $except  user ids
     */
    public function holderOf(string $roleKey, array $except = []): ?User
    {
        foreach ($this->spec['people'] as $person) {
            $user = $this->userOf($person[0]);
            $roles = (array) ($person[13]['login'] ?? []);

            if ($user !== null && in_array($roleKey, $roles, true) && ! in_array($user->id, $except, true)
                && $this->memberships[$user->email]->status === CompanyUser::STATUS_ACTIVE) {
                return $user;
            }
        }

        foreach ($this->spec['members'] ?? [] as $member) {
            $user = $this->users[$member['email']] ?? null;
            if ($user !== null && in_array($roleKey, $member['roles'], true) && ! in_array($user->id, $except, true)) {
                return $user;
            }
        }

        return null;
    }

    public function owner(): User
    {
        return $this->holderOf('owner') ?? throw new RuntimeException("{$this->company->name}: no owner.");
    }

    /**
     * HR, or the owner in companies without an HR administrator.
     */
    public function hr(): User
    {
        return $this->holderOf('hr_admin') ?? $this->owner();
    }

    public function payroll(): User
    {
        return $this->holderOf('payroll_admin') ?? $this->owner();
    }

    /**
     * A date from the definition: an absolute date ("2021-04-12") or one relative to today ("-10 days").
     */
    public static function date(string $value): string
    {
        return Carbon::parse($value)->toDateString();
    }

    /**
     * The working day on or after today + the offset, for an employee's location.
     */
    public function workingDay(int $offsetDays, ?string $locationId = null, int $direction = 1): string
    {
        $calendar = app(WorkCalendar::class);
        $day = now()->startOfDay()->addDays($offsetDays);

        while (! $calendar->isWorkingDay($day->toDateString(), $locationId)) {
            $day->addDays($direction);
        }

        return $day->toDateString();
    }

    /**
     * The date after adding working days (count includes the start day).
     */
    public function addWorkingDays(string $start, float $days, ?string $locationId = null): string
    {
        $calendar = app(WorkCalendar::class);
        $day = Carbon::parse($start);
        $remaining = (int) ceil($days) - 1;

        while ($remaining > 0) {
            $day->addDay();
            if ($calendar->isWorkingDay($day->toDateString(), $locationId)) {
                $remaining--;
            }
        }

        return $day->toDateString();
    }

    /**
     * Runs a callback signed in as a user, so the app records them as the actor (activity, approvals).
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function actingAs(?User $user, Closure $callback): mixed
    {
        $guard = auth()->guard();
        $previous = $guard->user();
        $request = request();

        $user === null ? $guard->forgetUser() : $guard->setUser($user);
        $request->setUserResolver(fn () => $user);

        try {
            return $callback();
        } finally {
            $previous === null ? $guard->forgetUser() : $guard->setUser($previous);
            $request->setUserResolver(fn () => $previous);
        }
    }

    /**
     * A stable number from 0 to $max - 1 for a key, so the data is the same on every run.
     */
    public static function pick(string $key, int $max): int
    {
        return $max <= 0 ? 0 : crc32($key) % $max;
    }
}
