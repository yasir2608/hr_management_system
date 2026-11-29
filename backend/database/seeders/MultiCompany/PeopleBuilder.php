<?php

namespace Database\Seeders\MultiCompany;

use App\Access\StarterRoles;
use App\Employees\EmployeeRecord;
use App\Employees\StatusLifecycle;
use App\Models\Employee;
use App\Models\EmployeeBankAccount;
use App\Models\EmployeePayItem;
use App\Models\EmployeeTaxDetail;
use App\Models\Role;
use App\Models\RoleAssignment;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Employees and everything on their record. History is written through EmployeeRecord, so the
 * current_* columns always match the history row in force today:
 *
 * 1. everyone joins (job, location, status, manager, starting pay), managers before reports
 * 2. later changes (promotions, moves, new managers, pay reviews) in date order
 * 3. status changes (on leave, back, ended) last, so nobody reports to someone who has left
 *
 * A person row: [number, first, last, gender, title, department, team, location code, arrangement,
 * employment type, manager number, start date, pay [basis, amount, frequency, hours a week], extras].
 */
final class PeopleBuilder
{
    private const CURRENCIES = ['PK' => 'PKR', 'GB' => 'GBP', 'US' => 'USD'];

    private const BANKS = [
        'PK' => [['HBL', 'HABB'], ['Meezan Bank', 'MEZN'], ['United Bank Limited', 'UNIL'], ['MCB Bank', 'MUCB'], ['Bank Alfalah', 'ALFH']],
        'GB' => [['Barclays', '20'], ['HSBC UK', '40'], ['Lloyds Bank', '30'], ['NatWest', '60'], ['Monzo', '04']],
        'US' => [['JPMorgan Chase', '021000021'], ['Bank of America', '026009593'], ['Wells Fargo', '121000248'], ['Chase (California)', '322271627']],
    ];

    private const NI_PREFIXES = ['AB', 'CE', 'JT', 'KL', 'MR', 'NP', 'PR', 'SW', 'TM', 'WZ', 'HG', 'GY'];

    private const US_STATES = ['WA', 'TX', 'CA', 'NY', 'IL', 'MA', 'FL'];

    private const STREETS = [
        'PK' => ['Main Boulevard', 'Canal Road', 'Jail Road', 'Shahrah-e-Faisal', 'Club Road', 'Satellite Town Road', 'Jinnah Avenue'],
        'GB' => ['High Street', 'Station Road', 'Church Lane', 'Victoria Road', 'Park Avenue', 'Mill Lane', 'Queen Street'],
        'US' => ['Maple Avenue', 'Oak Street', 'Washington Boulevard', 'Lakeview Drive', 'Pine Street', 'Elm Court', 'Cedar Lane'],
    ];

    private const CONTACTS = [
        'PK' => [['Ayesha', 'Spouse'], ['Tariq', 'Father'], ['Nusrat', 'Mother'], ['Bilal', 'Brother'], ['Sana', 'Sister']],
        'GB' => [['Emma', 'Partner'], ['David', 'Father'], ['Susan', 'Mother'], ['James', 'Brother'], ['Chloe', 'Spouse']],
        'US' => [['Jennifer', 'Spouse'], ['Michael', 'Father'], ['Linda', 'Mother'], ['Chris', 'Partner'], ['Ashley', 'Sister']],
    ];

    public function __construct(private readonly EmployeeRecord $record, private readonly StatusLifecycle $lifecycle) {}

    public function build(SeedContext $context): void
    {
        foreach ($context->spec['people'] as $person) {
            $this->join($context, $person);
        }

        $this->changes($context);
        $this->statuses($context);
        $this->managerRoles($context);
        $this->scopedRoles($context);
    }

    /**
     * @param  array<int, mixed>  $person
     */
    private function join(SeedContext $context, array $person): void
    {
        [$number, $first, $last, $gender, $title, $department, $team, $locationCode, $arrangement, $type, $managerNumber, $start, $pay, $extra] = $person;
        $start = SeedContext::date($start);
        $location = $context->locations[$locationCode] ?? throw new RuntimeException("{$context->company->name}: {$number} has unknown location {$locationCode}.");
        $country = $location->country_code;
        $initialPay = $extra['starting_pay'] ?? $pay;
        $user = $context->userOf($number);
        $onboarding = (bool) ($extra['onboarding'] ?? false);
        $recentJoiner = ! $onboarding && Carbon::parse($start)->greaterThan(now()->subDays(90));

        $employee = Employee::query()->create([
            'employee_number' => $number,
            'first_name' => $first,
            'last_name' => $last,
            'preferred_name' => $extra['preferred'] ?? null,
            'work_email' => $context->logins[$number] ?? strtolower(str_replace([' ', "'"], '', "{$first}.{$last}")).'@'.$context->domain(),
            'personal_email' => strtolower(str_replace([' ', "'"], '', "{$first}{$last}")).'@personal.example',
            'phone' => $extra['phone'] ?? $this->phone($country, $number),
            'date_of_birth' => $extra['dob'] ?? now()->subYears(24 + SeedContext::pick($number.'age', 30))->subDays(SeedContext::pick($number.'day', 360))->toDateString(),
            'gender' => $gender,
            'nationality' => $extra['nationality'] ?? $country,
            'address_line1' => (SeedContext::pick($number.'house', 180) + 4).' '.self::STREETS[$country][SeedContext::pick($number.'street', 7)],
            'city' => $location->city,
            'region' => $location->region,
            'postal_code' => $location->postal_code,
            'address_country' => $country,
            'emergency_contact_name' => self::CONTACTS[$country][SeedContext::pick($number.'kin', 5)][0].' '.$last,
            'emergency_contact_relationship' => self::CONTACTS[$country][SeedContext::pick($number.'kin', 5)][1],
            'emergency_contact_phone' => $this->phone($country, $number.'kin'),
            'start_date' => $start,
            'work_country' => $country,
            'current_status' => $onboarding || $recentJoiner ? Employee::STATUS_ONBOARDING : Employee::STATUS_ACTIVE,
            'user_id' => $user?->id,
        ]);

        $this->record->changeJob($employee, [
            'job_title' => $extra['starting_title'] ?? $title,
            'department_id' => $context->departments[$department]->id,
            'team_id' => $team === null ? null : $context->teams[$team]->id,
            'employment_type' => $type,
            'working_hours_per_day' => $extra['hours'] ?? ($type === 'part_time' ? 4 : 8),
        ], $start, 'Joined');
        $this->record->changeLocation($employee, $location->id, $arrangement, $start, 'Joined');

        if ($onboarding || $recentJoiner) {
            $this->record->changeStatus($employee, Employee::STATUS_ONBOARDING, $start, 'Joined');
            $activeFrom = Carbon::parse($start)->addDays(10)->toDateString();
            if ($recentJoiner && $activeFrom <= now()->toDateString()) {
                $this->record->changeStatus($employee, Employee::STATUS_ACTIVE, $activeFrom, 'Onboarding complete');
            }
        } else {
            $this->record->changeStatus($employee, Employee::STATUS_ACTIVE, $start, 'Joined');
        }

        if ($managerNumber !== null) {
            $this->record->changeManager($employee, $context->employee($managerNumber)->id, $start, 'Joined');
        }

        $missing = $extra['missing'] ?? [];

        if (! in_array('pay', $missing, true)) {
            [$basis, $amount, $frequency, $hoursPerWeek] = [...$initialPay, null];
            $this->record->changeCompensation($employee, [
                'pay_basis' => $basis, 'amount' => $amount, 'currency' => self::CURRENCIES[$country], 'frequency' => $frequency, 'hours_per_week' => $hoursPerWeek,
            ], $start, 'Starting pay');
        }

        if (! in_array('tax', $missing, true)) {
            EmployeeTaxDetail::query()->create(['employee_id' => $employee->id, 'country_code' => $country, 'details' => $this->taxDetails($country, $number, $location->region, $extra)]);
        }

        if (! in_array('bank', $missing, true)) {
            EmployeeBankAccount::query()->create(['employee_id' => $employee->id, ...$this->bankAccount($country, $number, "{$first} {$last}")]);
        }

        foreach ($extra['items'] ?? [] as $item) {
            [$kind, $name, $calculation, $value, $taxable] = $item;
            EmployeePayItem::query()->create([
                'employee_id' => $employee->id, 'kind' => $kind, 'name' => $name, 'calculation' => $calculation,
                'amount' => $calculation === 'fixed' ? $value : null, 'percent' => $calculation === 'percent' ? $value : null,
                'taxable' => $taxable, 'valid_from' => SeedContext::date($item[5] ?? $start), 'valid_to' => isset($item[6]) ? SeedContext::date($item[6]) : null,
                'notes' => $item[7] ?? null, 'created_by' => $context->payroll()->id,
            ]);
        }

        $group = $extra['group'] ?? collect($context->payrollGroups)->first(fn ($group) => $group->country_code === $country)?->name;
        if ($group) {
            $employee->forceFill(['payroll_group_id' => $context->payrollGroups[$group]->id])->save();
        }

        $context->employees[$number] = $employee;
    }

    /**
     * Promotions, moves, new managers and pay reviews, oldest first across the company.
     */
    private function changes(SeedContext $context): void
    {
        $changes = [];
        foreach ($context->spec['people'] as $person) {
            foreach ($person[13]['changes'] ?? [] as $change) {
                $changes[] = [$person, $change, SeedContext::date($change[1])];
            }
        }
        usort($changes, fn (array $a, array $b): int => $a[2] <=> $b[2]);

        $actor = $context->hr();
        foreach ($changes as [$person, $change, $date]) {
            $employee = $context->employee($person[0])->refresh();

            match ($change[0]) {
                'job' => $this->record->changeJob($employee, [
                    'job_title' => $change[2]['title'] ?? $employee->current_job_title,
                    'department_id' => isset($change[2]['department']) ? $context->departments[$change[2]['department']]->id : $employee->current_department_id,
                    'team_id' => array_key_exists('team', $change[2]) ? ($change[2]['team'] === null ? null : $context->teams[$change[2]['team']]->id) : $employee->current_team_id,
                    'employment_type' => $change[2]['type'] ?? $employee->current_employment_type,
                    'working_hours_per_day' => $change[2]['hours'] ?? null,
                ], $date, $change[3], $actor),
                'manager' => $this->record->changeManager($employee, $context->employee($change[2])->id, $date, $change[3], $actor),
                'location' => $this->record->changeLocation($employee, $context->locations[$change[2]]->id, $change[3], $date, $change[4], $actor),
                'pay' => $this->record->changeCompensation($employee, [
                    'pay_basis' => $person[12][0], 'amount' => $change[2], 'currency' => self::CURRENCIES[$employee->work_country],
                    'frequency' => $person[12][2], 'hours_per_week' => $person[12][3] ?? null,
                ], $date, $change[3], $actor),
                default => throw new RuntimeException("Unknown change {$change[0]}."),
            };
        }
    }

    /**
     * Going on leave, coming back and leaving, through the app's status rules.
     */
    private function statuses(SeedContext $context): void
    {
        $moves = [];
        foreach ($context->spec['people'] as $person) {
            $statuses = $person[13]['status'] ?? [];
            foreach (is_string($statuses[0] ?? null) ? [$statuses] : $statuses as $status) {
                $moves[] = [$person[0], $status, SeedContext::date($status[1])];
            }
        }
        usort($moves, fn (array $a, array $b): int => $a[2] <=> $b[2]);

        $actor = $context->hr();
        SeedContext::actingAs($actor, function () use ($moves, $context, $actor): void {
            foreach ($moves as [$number, $status, $date]) {
                $employee = $context->employee($number)->refresh();
                $this->lifecycle->change($employee, $status[0], $date, $status[2], $actor, removeAccess: $status[0] === Employee::STATUS_ENDED && $employee->user_id !== null);
                $context->employees[$number] = $employee->refresh();
            }
        });

        foreach ($context->employees as $number => $employee) {
            $context->employees[$number] = $employee->refresh();
        }
    }

    /**
     * Everyone who signs in and has people reporting to them manages their whole reporting line.
     */
    private function managerRoles(SeedContext $context): void
    {
        $owner = $context->owner();

        foreach ($context->employees as $number => $employee) {
            $user = $context->userOf($number);
            if ($user === null || $employee->current_status === Employee::STATUS_ENDED || $context->memberships[$user->email]->status !== 'active') {
                continue;
            }

            $roles = (array) ($context->spec['people'][$this->index($context, $number)][13]['login'] ?? []);
            $hasReports = Employee::query()->where('current_manager_id', $employee->id)->where('current_status', '!=', Employee::STATUS_ENDED)->exists();

            if (in_array(Role::MANAGER, $roles, true) || ($hasReports && ! in_array(Role::OWNER, $roles, true))) {
                StarterRoles::assign($context->memberships[$user->email], Role::MANAGER, $owner->id, RoleAssignment::SCOPE_REPORTING_LINE, $employee->id, true);
            }

            // Everyone can use their own self-service pages.
            if (! in_array(Role::OWNER, $roles, true)) {
                StarterRoles::assign($context->memberships[$user->email], Role::EMPLOYEE, $owner->id);
            }
        }
    }

    /**
     * Roles limited to a team, a location or a reporting line, from the definition's "scopes".
     */
    private function scopedRoles(SeedContext $context): void
    {
        $owner = $context->owner();

        foreach ($context->spec['scopes'] ?? [] as [$who, $role, $scopeType, $reference, $indirect]) {
            $user = str_contains($who, '@') ? $context->user($who) : $context->userOf($who);
            $scopeId = match ($scopeType) {
                RoleAssignment::SCOPE_TEAM => $context->teams[$reference]->id,
                RoleAssignment::SCOPE_LOCATION => $context->locations[$reference]->id,
                RoleAssignment::SCOPE_REPORTING_LINE => $context->employee($reference)->id,
                default => null,
            };
            StarterRoles::assign($context->memberships[$user->email], $role, $owner->id, $scopeType, $scopeId, $indirect);
        }
    }

    private function index(SeedContext $context, string $number): int
    {
        foreach ($context->spec['people'] as $index => $person) {
            if ($person[0] === $number) {
                return $index;
            }
        }

        throw new RuntimeException("No person {$number}.");
    }

    private function phone(string $country, string $key): string
    {
        $digits = str_pad((string) (crc32($key) % 10000000), 7, '0', STR_PAD_LEFT);

        return match ($country) {
            'PK' => '+92 3'.(SeedContext::pick($key.'net', 5) + 0).(SeedContext::pick($key.'n2', 9) + 1).' '.$digits,
            'GB' => '+44 7'.(SeedContext::pick($key.'net', 9) + 1).'00 '.substr($digits, 1),
            default => '+1 '.(200 + SeedContext::pick($key.'area', 700)).'-555-'.substr($digits, 3),
        };
    }

    /**
     * Identifiers in the formats config/countries.php checks.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, string>
     */
    private function taxDetails(string $country, string $number, ?string $region, array $extra): array
    {
        $seed = crc32($number.'tax');

        $details = match ($country) {
            'PK' => [
                'cnic' => match ($region) {
                    'Sindh' => '42101',
                    'Islamabad' => '61101',
                    default => $region === 'Punjab' && str_contains($number, 'F') ? '33100' : '35202',
                }.'-'.str_pad((string) ($seed % 10000000), 7, '0', STR_PAD_LEFT).'-'.($seed % 9 + 1),
                'ntn' => str_pad((string) ($seed % 10000000), 7, '0', STR_PAD_LEFT).'-'.($seed % 10),
                'eobi_number' => 'EOBI-'.str_pad((string) ($seed % 1000000), 6, '0', STR_PAD_LEFT),
                'province' => in_array($region, ['Punjab', 'Sindh', 'Khyber Pakhtunkhwa', 'Balochistan', 'Islamabad'], true) ? $region : 'Punjab',
                'eobi_covered' => 'yes',
                'social_security_covered' => 'auto',
            ],
            'GB' => [
                'ni_number' => self::NI_PREFIXES[$seed % count(self::NI_PREFIXES)].' '.implode(' ', str_split(str_pad((string) ($seed % 1000000), 6, '0', STR_PAD_LEFT), 2)).' '.['A', 'B', 'C', 'D'][$seed % 4],
                'tax_code' => '1257L',
                'student_loan_plan' => ['none', 'none', 'plan_2', 'plan_1', 'none', 'plan_5'][$seed % 6],
                'pension_opt_out' => 'no',
                'ni_category' => 'A',
            ],
            default => [
                'ssn' => (100 + $seed % 565).'-'.str_pad((string) ($seed % 98 + 1), 2, '0', STR_PAD_LEFT).'-'.str_pad((string) ($seed % 9998 + 1), 4, '0', STR_PAD_LEFT),
                'filing_status' => ['single', 'married_jointly', 'single', 'head_of_household'][$seed % 4],
                'work_state' => in_array($region, self::US_STATES, true) ? $region : 'Other',
            ],
        };

        return [...$details, ...($extra['tax'] ?? [])];
    }

    /**
     * @return array{account_holder: string, bank_name: string, account_number: string, bank_code: string, account_last4: string}
     */
    private function bankAccount(string $country, string $number, string $holder): array
    {
        $seed = crc32($number.'bank');
        [$bank, $code] = self::BANKS[$country][$seed % count(self::BANKS[$country])];

        [$account, $bankCode] = match ($country) {
            'PK' => [
                $digits = str_pad((string) ($seed % 100000000), 8, '0', STR_PAD_LEFT).str_pad((string) (crc32($number) % 100000000), 8, '0', STR_PAD_LEFT),
                self::pakistaniIban($code.$digits),
            ],
            'GB' => [str_pad((string) ($seed % 100000000), 8, '0', STR_PAD_LEFT), $code.str_pad((string) ($seed % 10000), 4, '0', STR_PAD_LEFT)],
            default => [(string) (1000000000 + $seed % 8999999999), $code],
        };

        return ['account_holder' => $holder, 'bank_name' => $bank, 'account_number' => $account, 'bank_code' => $bankCode, 'account_last4' => substr($account, -4)];
    }

    /**
     * A Pakistani IBAN with correct ISO 13616 check digits for a bank code and account.
     */
    public static function pakistaniIban(string $bban): string
    {
        $numeric = preg_replace_callback('/[A-Z]/', fn (array $match): string => (string) (ord($match[0]) - 55), $bban.'PK00');
        $remainder = 0;
        foreach (str_split($numeric) as $digit) {
            $remainder = ($remainder * 10 + (int) $digit) % 97;
        }

        return 'PK'.str_pad((string) (98 - $remainder), 2, '0', STR_PAD_LEFT).$bban;
    }
}
