<?php

namespace Database\Seeders;

use App\Employees\EmployeeRecord;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\CompanyHoliday;
use App\Models\CompanyPreference;
use App\Models\CompanyUser;
use App\Models\Contractor;
use App\Models\Employee;
use App\Models\EmployeeBankAccount;
use App\Models\EmployeeCompensation;
use App\Models\EmployeeTaxDetail;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Location;
use App\Models\PayrollGroup;
use App\Models\PayrollRun;
use App\Models\User;
use Database\Seeders\MultiCompany\AttendanceBuilder;
use Database\Seeders\MultiCompany\ContractorBuilder;
use Database\Seeders\MultiCompany\Holidays;
use Database\Seeders\MultiCompany\LeaveBuilder;
use Database\Seeders\MultiCompany\PayrollBuilder;
use Database\Seeders\MultiCompany\PeopleBuilder;
use Database\Seeders\MultiCompany\SeedContext;

/**
 * Day-to-day activity for Northstar Studio, the company the demo owner opens first: pay, tax and bank details, three
 * approved UK payroll runs with payslips and Bacs files plus this month's calculated run, contractors with invoices,
 * holidays, leave requests (some waiting for Sarah), and attendance for the last 30 days with two corrections.
 *
 * Uses the same builders as the ten demo companies (MultiCompany/*), through a SeedContext made from the rows
 * DemoSeeder created. Each part is skipped when it already exists, so DemoSeeder stays safe to run again.
 * The US is deliberately left without payroll set-up and Pakistan without runs (its only employee is still
 * onboarding), so the demo also shows those warnings.
 *
 * Must run inside Northstar's company context.
 */
final class NorthstarActivity
{
    /** Northstar employee number => [login roles], for the people who sign in. */
    private const LOGINS = [
        'NS-000' => ['sarah@northstar.example', ['owner']],
        'NS-006' => ['helen@northstar.example', ['hr_admin']],
        'NS-007' => ['paul@northstar.example', ['payroll_admin']],
        'NS-002' => ['noah@northstar.example', ['manager']],
        'NS-001' => ['ava@northstar.example', ['employee']],
    ];

    /** Employee number => [pay basis, amount, frequency] for people paid through payroll (UK and Pakistan groups). */
    private const PAY = [
        'NS-000' => ['salary', 120000, 'annual'],
        'NS-006' => ['salary', 58000, 'annual'],
        'NS-007' => ['salary', 46000, 'annual'],
        'NS-002' => ['salary', 85000, 'annual'],
        'NS-001' => ['salary', 52000, 'annual'],
        'NS-004' => ['salary', 420000, 'monthly'],
    ];

    /** Employee number => UK student loan plan (for realistic deductions). */
    private const STUDENT_LOANS = ['NS-001' => 'plan_2', 'NS-007' => 'plan_5'];

    public function seed(Company $company): void
    {
        $context = $this->context($company);

        $this->payDetails();
        $this->holidays();

        if (Contractor::query()->doesntExist()) {
            app(ContractorBuilder::class)->build($context);
        }

        if (LeaveRequest::query()->where('reason', 'Long weekend in Lisbon.')->doesntExist()) {
            app(LeaveBuilder::class)->requests($context, $context->spec['leave']['requests']);
        }

        if (AttendanceRecord::query()->doesntExist()) {
            $preferences = CompanyPreference::current();
            $preferences->forceFill(['attendance_started_on' => now()->subDays(30)->toDateString()])->save();
            app(AttendanceBuilder::class)->build($context);
        }

        if (PayrollRun::query()->doesntExist()) {
            app(PayrollBuilder::class)->build($context);
        }
    }

    /**
     * A SeedContext over Northstar's existing rows, with the parts of a company definition the builders read.
     */
    private function context(Company $company): SeedContext
    {
        $people = [];
        foreach (self::LOGINS as $number => [, $roles]) {
            $people[] = [$number, ...array_fill(1, 12, null), ['login' => $roles]];
        }

        $context = new SeedContext($company, [
            'name' => $company->name,
            'domain' => 'northstar.example',
            'settings' => ['timezone' => 'Europe/London'],
            'people' => $people,
            'payroll' => [
                'runs' => ['approved' => 3, 'current' => PayrollRun::CALCULATED, 'skip_groups' => ['Pakistan monthly']],
                'bank_format' => ['country' => 'GB', 'template' => 'uk_bacs_csv', 'name' => 'Lloyds Bacs', 'settings' => [
                    'originator_name' => 'NORTHSTAR STUDIO', 'originator_sort_code' => '309950', 'originator_account_number' => '28461937', 'service_user_number' => '418822', 'payment_reference' => 'SALARY',
                ]],
            ],
            'contractors' => [
                [
                    'kind' => 'person', 'name' => 'Priya Nair', 'email' => 'priya@priyanair.example', 'country' => 'GB', 'currency' => 'GBP', 'owner' => 'NS-002',
                    'contracts' => [['Brand illustration set', '-90 days', '+60 days', '+30 days', 14, 'daily', 450, 'GBP', 'active', 'Two days a week.']],
                    'invoices' => [
                        [0, 'PN-0042', '-38 days', '-8 days', 3600, 'paid', 'October: 8 days', ['paid' => ['-9 days', 'BACS-NS-1107', 'bank_transfer']]],
                        [0, 'PN-0043', '-4 days', '+26 days', 4050, 'pending_review', 'November: 9 days'],
                    ],
                ],
                [
                    'kind' => 'supplier', 'name' => 'Brightline Studios', 'legal_name' => 'Brightline Studios Ltd', 'email' => 'accounts@brightline.example', 'country' => 'GB',
                    'currency' => 'GBP', 'owner' => 'NS-000',
                    'contacts' => [['Tom Reeves', 'Producer', 'tom@brightline.example', '+44 20 7946 0521', true]],
                    'contracts' => [['Product launch video', '-45 days', '+20 days', null, 30, 'fixed_fee', 18000, 'GBP', 'active', 'Paid in two halves.']],
                    'invoices' => [[0, 'BLS-2291', '-15 days', '+15 days', 9000, 'approved', 'First half: script and storyboard']],
                ],
                [
                    'kind' => 'person', 'name' => 'Daniel Okoro', 'email' => 'daniel@okoro.example', 'country' => 'US', 'currency' => 'USD', 'owner' => 'NS-006',
                    'contracts' => [['Recruitment support, New York', '-160 days', '-20 days', null, 14, 'monthly', 4500, 'USD', 'ended', null]],
                    'invoices' => [[0, 'DO-118', '-22 days', '+8 days', 4500, 'received', 'Final month']],
                ],
            ],
            'leave' => ['requests' => [
                ['NS-001', 'AL', -40, 3, 'approved', 'Long weekend in Lisbon.'],
                ['NS-002', 'SL', -15, 1, 'approved', 'Migraine.'],
                ['NS-007', 'AL', -25, 2, 'approved', 'Moving house.'],
                ['NS-003', 'AL', -8, 2, 'approved', 'Family event in Boston.', ['by' => 'hr']],
                ['NS-007', 'AL', 0, 2, 'approved', 'Dentist and errands.'],
                ['NS-001', 'AL', 12, 2, 'pending', 'Christmas shopping and a family visit.'],
                ['NS-006', 'AL', 20, 3, 'pending', 'New Year in Edinburgh.'],
                ['NS-002', 'AL', 30, 3, 'pending', 'Skiing in the Alps.'],
                ['NS-007', 'SL', -5, 1, 'declined', 'Feeling unwell.', ['comment' => 'This was the payroll cut-off day; please talk to me first.']],
            ]],
            'attendance' => ['corrections' => [
                ['NS-001', 'missed_clock_out', 2, '09:00', '17:30', 'pending', 'Forgot to clock out after the design review.'],
                ['NS-002', 'fix_times', 4, '08:45', '17:30', 'approved', 'Clocked in late: the badge reader was down.'],
            ]],
        ]);

        foreach (self::LOGINS as $number => [$email]) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $context->users[$email] = $user;
            $context->memberships[$email] = CompanyUser::query()->where('company_id', $company->id)->where('user_id', $user->id)->firstOrFail();
            $context->logins[$number] = $email;
        }
        $context->employees = Employee::query()->get()->keyBy('employee_number')->all();
        $context->locations = Location::query()->get()->keyBy('code')->all();
        $context->leaveTypes = LeaveType::query()->get()->keyBy('code')->all();
        $context->payrollGroups = PayrollGroup::query()->get()->keyBy('name')->all();

        return $context;
    }

    /**
     * Starting pay, tax details and a bank account for everyone in a payroll group.
     */
    private function payDetails(): void
    {
        $record = app(EmployeeRecord::class);

        foreach (self::PAY as $number => [$basis, $amount, $frequency]) {
            $employee = Employee::query()->where('employee_number', $number)->first();
            if ($employee === null || EmployeeCompensation::query()->where('employee_id', $employee->id)->exists()) {
                continue;
            }

            $country = $employee->work_country;
            $record->changeCompensation($employee, [
                'pay_basis' => $basis, 'amount' => $amount, 'currency' => $country === 'PK' ? 'PKR' : 'GBP', 'frequency' => $frequency, 'hours_per_week' => null,
            ], $employee->start_date->toDateString(), 'Starting pay');

            $seed = crc32($number);
            EmployeeTaxDetail::query()->create(['employee_id' => $employee->id, 'country_code' => $country, 'details' => $country === 'PK'
                ? ['cnic' => '35202-'.str_pad((string) ($seed % 10000000), 7, '0', STR_PAD_LEFT).'-'.($seed % 9 + 1), 'province' => 'Punjab', 'eobi_covered' => 'yes', 'social_security_covered' => 'auto']
                : ['ni_number' => 'JT '.implode(' ', str_split(str_pad((string) ($seed % 1000000), 6, '0', STR_PAD_LEFT), 2)).' C', 'tax_code' => '1257L',
                    'student_loan_plan' => self::STUDENT_LOANS[$number] ?? 'none', 'pension_opt_out' => 'no', 'ni_category' => 'A'],
            ]);

            $account = str_pad((string) ($seed % 100000000), 8, '0', STR_PAD_LEFT);
            EmployeeBankAccount::query()->create($country === 'PK'
                ? ['employee_id' => $employee->id, 'account_holder' => $employee->fullName(), 'bank_name' => 'Meezan Bank', 'account_number' => $account.'00000001', 'bank_code' => PeopleBuilder::pakistaniIban('MEZN'.$account.'00000001'), 'account_last4' => '0001']
                : ['employee_id' => $employee->id, 'account_holder' => $employee->fullName(), 'bank_name' => 'Lloyds Bank', 'account_number' => $account, 'bank_code' => '309950', 'account_last4' => substr($account, -4)]);
        }
    }

    private function holidays(): void
    {
        if (CompanyHoliday::query()->exists()) {
            return;
        }

        $codes = ['LDN' => Holidays::england('LDN'), 'NYC' => Holidays::unitedStates('NYC'), 'LHR' => Holidays::pakistan('LHR')];
        $locations = Location::query()->pluck('id', 'code');

        foreach ($codes as $rows) {
            foreach ($rows as [$date, $name, $code]) {
                CompanyHoliday::query()->create(['date' => $date, 'name' => $name, 'location_id' => $locations[$code] ?? null]);
            }
        }
    }
}
