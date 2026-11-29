<?php

namespace Database\Seeders\MultiCompany\Companies;

use Database\Seeders\MultiCompany\Holidays;
use Database\Seeders\MultiCompany\SeedContext;

/**
 * Bramble & Oak: an independent homeware retailer with shops in Edinburgh and Bristol.
 * Europe/London, GBP, Monday to Saturday.
 *
 * Covers: holidays per location (Scottish bank holidays such as St Andrew’s Day for Edinburgh,
 * English ones for Bristol), mostly part-time hourly staff with a part-time leave policy,
 * open/close rotation, several clock-ins a day, unpaid days beyond the balance, four-weekly
 * payroll, a seasonal fixed-term starter and a fixed-term contract that ended.
 */
final class BrambleOakRetail
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'name' => 'Bramble & Oak',
            'legal_name' => 'Bramble & Oak Homeware Ltd',
            'country' => 'GB',
            'domain' => 'brambleoak.example',
            'contact_email' => 'hello@brambleoak.example',
            'phone' => '+44 131 496 0204',
            'address' => ['48 George Street', 'Edinburgh', 'City of Edinburgh', 'EH2 2LE'],
            'settings' => ['timezone' => 'Europe/London', 'currency' => 'GBP', 'work_days' => [1, 2, 3, 4, 5, 6], 'week_start_day' => 1, 'date_format' => 'd/m/Y'],
            'preferences' => [
                'leave_year_start_month' => 1, 'half_day_leave_allowed' => true, 'insufficient_balance_rule' => 'allow_unpaid',
                'attendance_enabled' => true, 'attendance_started_on' => SeedContext::date('-35 days'), 'attendance_restriction' => 'none',
                'standard_hours_per_day' => 7.5, 'allow_multiple_clock_ins' => true, 'confirmed_at' => now()->subMonths(9),
            ],
            'payroll' => [
                'countries' => ['GB'], 'primary' => 'GB',
                'settings' => ['GB' => [
                    'currency' => 'GBP', 'pay_frequency' => 'four_weekly', 'anchor_date' => '2026-01-02', 'pay_date_rule' => 'days_after_period_end', 'pay_date_offset_days' => 4, 'input_cutoff_days' => 3,
                    'employer_details' => ['paye_reference' => '475/BO22931', 'accounts_office_reference' => '475PB00229310', 'pension_provider' => 'NEST', 'employment_allowance' => 'yes'],
                ]],
                'groups' => [['name' => 'Four-weekly payroll', 'country_code' => 'GB']],
                'runs' => ['approved' => 2, 'current' => 'in_review'],
            ],
            'locations' => [
                'EDI' => ['Edinburgh shop', 'GB', 'Edinburgh', 'City of Edinburgh', 'Europe/London', [55.9533, -3.1883, 80], '48 George Street', 'EH2 2LE'],
                'BRS' => ['Bristol shop', 'GB', 'Bristol', 'Bristol', 'Europe/London', [51.4545, -2.5879, 80], '17 Park Street', 'BS1 5NG'],
            ],
            'departments' => [
                'Head office' => ['HO', null],
                'Shops' => ['SHOP', null],
                'Visual merchandising' => ['VM', 'Shops'],
            ],
            'teams' => ['Edinburgh shop floor' => 'Shops', 'Bristol shop floor' => 'Shops'],
            'holidays' => [...Holidays::scotland('EDI'), ...Holidays::england('BRS')],
            'people' => [
                ['BO-001', 'Fiona', 'MacLeod', 'female', 'Founder and Managing Director', 'Head office', null, 'EDI', 'hybrid', 'full_time', null, '2015-03-02', ['salary', 85000, 'annual'], ['login' => ['owner']]],
                ['BO-002', 'Callum', 'Reid', 'male', 'Operations and People Manager', 'Head office', null, 'EDI', 'hybrid', 'full_time', 'BO-001', '2018-08-20', ['salary', 46000, 'annual'], ['login' => ['hr_admin', 'payroll_admin']]],
                ['BO-003', 'Morag', 'Stewart', 'female', 'Shop Manager, Edinburgh', 'Shops', 'Edinburgh shop floor', 'EDI', 'onsite', 'full_time', 'BO-001', '2017-05-15', ['salary', 34000, 'annual'], ['login' => ['manager']]],
                ['BO-004', 'Euan', 'Fraser', 'male', 'Sales Assistant', 'Shops', 'Edinburgh shop floor', 'EDI', 'onsite', 'part_time', 'BO-003', '2023-04-03', ['hourly', 12.21, 'hourly', 24], ['login' => true, 'hours' => 6]],
                ['BO-005', 'Kirsty', 'Baird', 'female', 'Sales Assistant', 'Shops', 'Edinburgh shop floor', 'EDI', 'onsite', 'part_time', 'BO-003', '2024-02-19', ['hourly', 12.21, 'hourly', 20], ['login' => true, 'hours' => 5]],
                ['BO-006', 'Jack', 'Thornton', 'male', 'Shop Manager, Bristol', 'Shops', 'Bristol shop floor', 'BRS', 'onsite', 'full_time', 'BO-001', '2019-09-09', ['salary', 33500, 'annual'], ['login' => ['manager']]],
                ['BO-007', 'Poppy', 'Ellis', 'female', 'Sales Assistant', 'Shops', 'Bristol shop floor', 'BRS', 'onsite', 'part_time', 'BO-006', '2022-10-10', ['hourly', 12.21, 'hourly', 24], ['login' => true, 'hours' => 6]],
                ['BO-008', 'Zara', 'Ahmed', 'female', 'Visual Merchandiser', 'Visual merchandising', null, 'BRS', 'onsite', 'full_time', 'BO-006', '2021-01-11', ['hourly', 13.5, 'hourly', 37.5], ['login' => true, 'hours' => 7.5]],
                ['BO-009', 'Sean', 'Murphy', 'male', 'Seasonal Sales Assistant', 'Shops', 'Bristol shop floor', 'BRS', 'onsite', 'fixed_term', 'BO-006', '-35 days', ['hourly', 12.21, 'hourly', 30], ['login' => true, 'hours' => 6, 'nationality' => 'IE']],
                ['BO-010', 'Ruth', 'Paterson', 'female', 'Sales Assistant', 'Shops', 'Edinburgh shop floor', 'EDI', 'onsite', 'fixed_term', 'BO-003', '2025-11-03', ['hourly', 12.21, 'hourly', 24], [
                    'login' => true, 'hours' => 6, 'status' => ['ended', '-100 days', 'End of fixed-term contract'],
                ]],
            ],
            'shifts' => [
                'Shop open' => ['08:30', '17:30', 45, 10, 10, '#315ee8', true],
                'Shop close' => ['12:00', '21:00', 45, 10, 10, '#b06a00', false],
            ],
            'rotations' => ['Open / close alternate weeks' => [['Shop open', 7], ['Shop close', 7]]],
            'assignments' => [
                ['BO-004', 'rotation', 'Open / close alternate weeks', '-63 days', null],
                ['BO-007', 'rotation', 'Open / close alternate weeks', '-56 days', null],
            ],
            'shift_requests' => [
                ['BO-005', 'Shop close', 3, 1, 'approved', 'Doctor’s appointment in the morning.'],
                ['BO-008', 'Shop close', 6, 2, 'pending', 'Window change for the Christmas display has to happen after closing.'],
            ],
            'hours_requests' => [['BO-005', 7, 12, 'pending', 'Would like more hours over December.']],
            'leave' => [
                'policies' => [
                    ['AL', 'Annual leave (full-time)', 28, 'upfront', 5, 'applies_to' => ['types' => ['full_time']]],
                    ['AL', 'Annual leave (part-time and fixed-term)', 16.5, 'upfront', 3, 'applies_to' => ['types' => ['part_time', 'fixed_term']]],
                    ['SL', 'Sick leave', 6, 'upfront', 0],
                    ['PL', 'Maternity leave', 130, 'upfront', 0],
                ],
                'requests' => [
                    ['BO-004', 'AL', -30, 2, 'approved', 'Gig in Glasgow.'],
                    ['BO-005', 'AL', 8, 1, 'pending', 'Sister’s graduation.'],
                    ['BO-007', 'SL', -5, 1, 'approved', 'Cold.'],
                    ['BO-008', 'AL', 20, 3, 'info_answered', 'Trip to Lahore for a family wedding.'],
                    ['BO-009', 'AL', 16, 3, 'declined', 'Christmas at home in Cork.', ['comment' => 'Seasonal staff cannot take leave in the last two weeks before Christmas, sorry.']],
                    ['BO-003', 'AL', -120, 5, 'approved', 'Holiday in Skye.'],
                    ['BO-006', 'AL', 25, 4, 'pending', 'Christmas with family in Devon.'],
                    ['BO-002', 'AL', -60, 3, 'approved', 'Week in Lisbon (part).'],
                    ['BO-010', 'AL', -150, 2, 'approved', 'Edinburgh Fringe shows.'],
                ],
            ],
            'attendance' => ['corrections' => [
                ['BO-005', 'missed_shift', 2, '08:30', '13:30', 'pending', 'Forgot my phone at home; the shop manager saw me in.'],
                ['BO-008', 'fix_times', 3, '07:30', '17:30', 'approved', 'Came in early to change the window display.'],
                ['BO-009', 'missed_clock_out', 1, '08:30', '17:45', 'approved', 'Left during the delivery rush and forgot to clock out.'],
            ]],
            'contractors' => [
                [
                    'kind' => 'supplier', 'name' => 'Thistle Shopfitting', 'legal_name' => 'Thistle Shopfitting Ltd', 'email' => 'accounts@thistleshopfit.example', 'country' => 'GB',
                    'currency' => 'GBP', 'owner' => 'BO-002',
                    'contracts' => [['Bristol shop refit', '-45 days', '+15 days', null, null, 'fixed_fee', 8400, 'GBP', 'active', 'New shelving and lighting.']],
                    'invoices' => [
                        [0, 'TS-0771', '-30 days', '-0 days', 4200, 'approved', 'Refit, stage 1 of 2'],
                        [0, 'TS-0790', '-3 days', '+27 days', 4200, 'received', 'Refit, stage 2 of 2'],
                    ],
                ],
                [
                    'kind' => 'supplier', 'name' => 'Coastal Cleaning Co', 'email' => 'invoices@coastalclean.example', 'country' => 'GB', 'currency' => 'GBP',
                    'contracts' => [['Weekly shop cleaning, Bristol', '2025-06-01', null, null, 30, 'monthly', 640, 'GBP', 'active', null]],
                    'invoices' => [[0, 'CCC-10-26', '-35 days', '-5 days', 640, 'paid', 'Cleaning, October', ['paid' => ['-7 days', 'FPS-BO-1022', 'bank_transfer']]]],
                ],
            ],
            'subscription' => ['plan' => 'Starter', 'status' => 'active', 'starts' => '2025-01-01'],
        ];
    }
}
