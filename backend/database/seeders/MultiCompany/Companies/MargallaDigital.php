<?php

namespace Database\Seeders\MultiCompany\Companies;

use Database\Seeders\MultiCompany\Holidays;
use Database\Seeders\MultiCompany\SeedContext;

/**
 * Margalla Digital: a software agency in Islamabad building apps for clients in the US and the
 * Gulf. Asia/Karachi, PKR, Monday to Friday.
 *
 * Covers: a "US overlap" shift ending after midnight, remote and hybrid staff, a sabbatical
 * (on leave, then back), a resignation that removed access, paternity and casual leave, an
 * outside payroll consultant (also a member of Meridian Bridge), the balance rule that blocks
 * over-long leave, a June 2026 payroll run only (later periods need the 2026–27 tax rules),
 * contractors invoicing in AED and USD.
 */
final class MargallaDigital
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'name' => 'Margalla Digital',
            'legal_name' => 'Margalla Digital (SMC-Private) Limited',
            'country' => 'PK',
            'domain' => 'margalladigital.example',
            'contact_email' => 'team@margalladigital.example',
            'phone' => '+92 51 2870 450',
            'address' => ['Office 5, Evacuee Trust Complex, F-5/1', 'Islamabad', 'Islamabad', '44000'],
            'settings' => ['timezone' => 'Asia/Karachi', 'currency' => 'PKR', 'work_days' => [1, 2, 3, 4, 5], 'week_start_day' => 1, 'date_format' => 'd/m/Y'],
            'preferences' => [
                'leave_year_start_month' => 1, 'half_day_leave_allowed' => true, 'insufficient_balance_rule' => 'block',
                'attendance_enabled' => true, 'attendance_started_on' => SeedContext::date('-30 days'), 'attendance_restriction' => 'none',
                'standard_hours_per_day' => 8, 'allow_multiple_clock_ins' => false, 'confirmed_at' => now()->subMonths(6),
            ],
            'payroll' => [
                'countries' => ['PK'], 'primary' => 'PK',
                'settings' => ['PK' => [
                    'currency' => 'PKR', 'pay_frequency' => 'monthly', 'period_start_day' => 1, 'pay_date_rule' => 'fixed_day', 'pay_day' => 1, 'input_cutoff_days' => 3,
                    'employer_details' => ['employer_ntn' => '8834021-0', 'eobi_employer_number' => 'EOBI-ISB-008812'],
                ]],
                'groups' => [['name' => 'Islamabad monthly', 'country_code' => 'PK']],
                'runs' => ['approved' => 1],
            ],
            'locations' => [
                'ISB' => ['Islamabad studio', 'PK', 'Islamabad', 'Islamabad', 'Asia/Karachi', [33.7294, 73.0931, 150], 'F-5/1, Evacuee Trust Complex', '44000'],
            ],
            'departments' => [
                'Leadership' => ['LEAD', null],
                'Engineering' => ['ENG', null],
                'Design' => ['DES', null],
                'Delivery' => ['DEL', null],
                'Operations' => ['OPS', null],
            ],
            'teams' => ['Mobile' => 'Engineering', 'Web' => 'Engineering'],
            'holidays' => Holidays::pakistan(),
            'members' => [
                ['email' => 'fatima.zahra@ledgerpk.example', 'name' => 'Fatima Zahra', 'roles' => ['payroll_admin'], 'joined' => '2025-12-01'],
            ],
            'people' => [
                ['MD-001', 'Hamza', 'Sheikh', 'male', 'Chief Executive Officer', 'Leadership', null, 'ISB', 'hybrid', 'full_time', null, '2019-01-07', ['salary', 900000, 'monthly'], ['login' => ['owner']]],
                ['MD-002', 'Mahnoor', 'Abbasi', 'female', 'HR and Operations Lead', 'Operations', null, 'ISB', 'onsite', 'full_time', 'MD-001', '2020-03-02', ['salary', 380000, 'monthly'], ['login' => ['hr_admin']]],
                ['MD-003', 'Faisal', 'Karim', 'male', 'Engineering Lead', 'Engineering', null, 'ISB', 'hybrid', 'full_time', 'MD-001', '2019-02-11', ['salary', 750000, 'monthly'], ['login' => ['manager']]],
                ['MD-004', 'Ayesha', 'Noor', 'female', 'Senior Flutter Developer', 'Engineering', 'Mobile', 'ISB', 'hybrid', 'full_time', 'MD-003', '2021-06-14', ['salary', 420000, 'monthly'], ['login' => ['manager']]],
                ['MD-005', 'Danish', 'Mirza', 'male', 'Backend Developer', 'Engineering', 'Web', 'ISB', 'remote', 'full_time', 'MD-003', '2022-01-10', ['salary', 310000, 'monthly'], ['login' => true]],
                ['MD-006', 'Iqra', 'Javed', 'female', 'QA Engineer', 'Engineering', 'Web', 'ISB', 'onsite', 'full_time', 'MD-003', '2022-09-19', ['salary', 220000, 'monthly'], ['login' => true]],
                ['MD-007', 'Sameer', 'Qureshi', 'male', 'UI/UX Designer', 'Design', null, 'ISB', 'hybrid', 'full_time', 'MD-001', '2021-11-01', ['salary', 260000, 'monthly'], [
                    'login' => true, 'status' => [['on_leave', '-45 days', 'Unpaid sabbatical: travelling'], ['active', '-5 days', 'Back from sabbatical']],
                ]],
                ['MD-008', 'Laiba', 'Hassan', 'female', 'Junior Developer', 'Engineering', 'Mobile', 'ISB', 'onsite', 'intern', 'MD-004', '-80 days', ['salary', 90000, 'monthly'], ['login' => true]],
                ['MD-009', 'Waqas', 'Butt', 'male', 'Project Manager', 'Delivery', null, 'ISB', 'onsite', 'full_time', 'MD-001', '2020-08-03', ['salary', 350000, 'monthly'], [
                    'login' => true, 'status' => ['ended', '-15 days', 'Resigned: moved to Toronto'],
                ]],
            ],
            'shifts' => [
                'Day' => ['10:00', '19:00', 60, 15, 10, '#315ee8', true],
                'US overlap' => ['15:00', '00:00', 60, 15, 10, '#5b3cc4', false],
            ],
            'assignments' => [['MD-004', 'shift', 'US overlap', '-120 days', null]],
            'shift_requests' => [
                ['MD-005', 'US overlap', 7, 3, 'pending', 'Client go-live in Houston needs me online in their morning.'],
                ['MD-006', 'US overlap', 2, 1, 'approved', 'Regression testing with the client’s QA team.'],
            ],
            'hours_requests' => [['MD-008', 6, 10, 'declined', 'Evening university classes start in January.']],
            'leave' => [
                'types' => [
                    ['Casual leave', 'CL', '#b06a00', true, true, 'manager', false, null],
                    ['Paternity leave', 'PT', '#0284c7', true, true, 'manager', true, null],
                ],
                'policies' => [
                    ['AL', 'Annual leave', 18, 'upfront', 5],
                    ['SL', 'Sick leave', 8, 'upfront', 0],
                    ['CL', 'Casual leave', 6, 'upfront', 0],
                    ['PL', 'Maternity leave', 90, 'upfront', 0],
                    ['PT', 'Paternity leave', 10, 'upfront', 0],
                ],
                'requests' => [
                    ['MD-004', 'AL', -100, 5, 'approved', 'Family trip to Skardu.'],
                    ['MD-005', 'SL', -9, 2, 'approved', 'Dengue fever.'],
                    ['MD-006', 'CL', 4, 1, 'pending', 'Sister’s mehndi.'],
                    ['MD-008', 'AL', 11, 2, 'declined', 'Trip home to Multan.', ['comment' => 'Sprint demo that week; how about the week after?']],
                    ['MD-003', 'AL', 30, 5, 'approved', 'Holiday in Istanbul.'],
                    ['MD-005', 'PT', 20, 5, 'info', 'Our first baby is due mid-December.'],
                    ['MD-002', 'AL', -70, 3, 'approved', 'Wedding in Abbottabad.'],
                    ['MD-009', 'AL', -60, 2, 'approved', 'Visa appointment in Islamabad.'],
                    ['MD-006', 'AL', 18, 3, 'cancelled', 'Trip to Naran.'],
                    ['MD-001', 'AL', 40, 5, 'pending', 'Annual leave with family.'],
                ],
            ],
            'attendance' => ['corrections' => [
                ['MD-005', 'missed_shift', 4, '10:00', '19:00', 'approved', 'Worked from home during the internet outage; logged hours in Jira.'],
                ['MD-006', 'missed_clock_out', 1, '10:05', '19:10', 'pending', 'Forgot to clock out before the bus.'],
                ['MD-008', 'fix_times', 2, '09:30', '18:30', 'declined', 'I was in early for the stand-up.'],
                ['MD-004', 'fix_times', 3, '15:00', '00:30', 'info', 'Stayed on the release call past midnight.'],
            ]],
            'contractors' => [
                [
                    'kind' => 'supplier', 'name' => 'Gulf Pixel Studio', 'legal_name' => 'Gulf Pixel Studio FZ-LLC', 'email' => 'accounts@gulfpixel.example', 'country' => 'AE',
                    'address' => 'Dubai Media City, Building 8', 'owner' => 'MD-001', 'currency' => 'AED',
                    'contracts' => [['3D product animation', '-60 days', '+120 days', '+90 days', 30, 'monthly', 7500, 'AED', 'active', null]],
                    'invoices' => [
                        [0, 'GPS-INV-2041', '-4 days', '+26 days', 7500, 'pending_review', 'Animation retainer, November'],
                        [0, 'GPS-INV-2003', '-34 days', '-4 days', 7500, 'paid', 'Animation retainer, October', ['paid' => ['-6 days', 'SWIFT-20261124', 'bank_transfer']]],
                    ],
                ],
                [
                    'kind' => 'person', 'name' => 'Jake Morrison', 'email' => 'jake@morrison.example', 'country' => 'US', 'owner' => 'MD-003', 'currency' => 'USD',
                    'contracts' => [['DevOps consulting', '-90 days', null, null, 14, 'hourly', 60, 'USD', 'active', 'Kubernetes cluster for the Houston client.']],
                    'invoices' => [
                        [0, 'JM-1102', '-12 days', '+3 days', 1800, 'received', '30 hours, November'],
                        [0, 'JM-1015', '-42 days', '-27 days', 2400, 'rejected', '40 hours, October', ['reason' => 'Hours do not match the agreed estimate of 32; please split out the extra work.']],
                    ],
                ],
            ],
            'update_requests' => [['MD-005', ['city' => 'Peshawar', 'region' => 'Khyber Pakhtunkhwa'], 'Moved back home; working remotely.', 'pending', null]],
            'subscription' => ['plan' => 'Starter', 'status' => 'active', 'starts' => '2025-12-01'],
        ];
    }
}
