<?php

namespace Database\Seeders\MultiCompany\Companies;

use Database\Seeders\MultiCompany\Holidays;
use Database\Seeders\MultiCompany\SeedContext;

/**
 * Desert Bloom Hospitality: a resort hotel in Phoenix with a smaller property in Las Vegas.
 * America/Phoenix (no daylight saving) and America/Los_Angeles (daylight saving), USD, open
 * seven days a week.
 *
 * Covers: 24/7 front desk on a 4-on/3-off rotation, a night audit shift past midnight that
 * does not follow daylight saving, several clock-ins a day, hourly staff paid weekly with a
 * NACHA file, leave beyond the balance taken as unpaid, a dismissal, a working hours increase,
 * one person as both HR and payroll administrator.
 */
final class DesertBloomHospitality
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'name' => 'Desert Bloom Hospitality',
            'legal_name' => 'Desert Bloom Hospitality Group LLC',
            'country' => 'US',
            'domain' => 'desertbloom.example',
            'contact_email' => 'people@desertbloom.example',
            'phone' => '+1 602-555-0177',
            'address' => ['4400 E Camelback Road', 'Phoenix', 'AZ', '85018'],
            'settings' => ['timezone' => 'America/Phoenix', 'currency' => 'USD', 'work_days' => [1, 2, 3, 4, 5, 6, 7], 'week_start_day' => 7, 'date_format' => 'm/d/Y'],
            'preferences' => [
                'leave_year_start_month' => 1, 'half_day_leave_allowed' => false, 'insufficient_balance_rule' => 'allow_unpaid',
                'attendance_enabled' => true, 'attendance_started_on' => SeedContext::date('-30 days'), 'attendance_restriction' => 'none',
                'standard_hours_per_day' => 8, 'allow_multiple_clock_ins' => true, 'confirmed_at' => now()->subMonths(5),
            ],
            'payroll' => [
                'countries' => ['US'], 'primary' => 'US',
                'settings' => ['US' => [
                    'currency' => 'USD', 'pay_frequency' => 'weekly', 'anchor_date' => '2026-01-04', 'pay_date_rule' => 'days_after_period_end', 'pay_date_offset_days' => 5, 'input_cutoff_days' => 2,
                    'employer_details' => ['ein' => '86-3301947', 'state_employer_ids' => 'AZ 12-345678; NV 445-90021', 'suta_rate' => '2.0'],
                ]],
                'groups' => [['name' => 'Weekly payroll', 'country_code' => 'US']],
                'runs' => ['approved' => 3, 'current' => 'draft'],
                'bank_format' => ['country' => 'US', 'template' => 'us_nacha_ach', 'name' => 'Chase ACH', 'settings' => [
                    'company_name' => 'DESERT BLOOM', 'company_id' => '1863301947', 'odfi_routing_number' => '322271627', 'odfi_name' => 'JPMORGAN CHASE BANK', 'entry_description' => 'PAYROLL',
                ]],
            ],
            'locations' => [
                'PHX' => ['Desert Bloom Resort, Phoenix', 'US', 'Phoenix', 'AZ', 'America/Phoenix', [33.5092, -111.9862, 300], '4400 E Camelback Road', '85018'],
                'LAS' => ['Desert Bloom Suites, Las Vegas', 'US', 'Las Vegas', 'NV', 'America/Los_Angeles', [36.1147, -115.1728, 300], '3150 Paradise Road', '89109'],
            ],
            'departments' => [
                'Management' => ['MGT', null],
                'Front Office' => ['FO', null],
                'Housekeeping' => ['HK', null],
                'Engineering' => ['ENG', null],
                'People and Payroll' => ['PPL', 'Management'],
            ],
            'holidays' => Holidays::unitedStates(),
            'people' => [
                ['DB-001', 'Carmen', 'Ortiz', 'female', 'General Manager', 'Management', null, 'PHX', 'onsite', 'full_time', null, '2016-02-01', ['salary', 145000, 'annual'], ['login' => ['owner']]],
                ['DB-002', 'Luis', 'Navarro', 'male', 'HR and Payroll Manager', 'People and Payroll', null, 'PHX', 'onsite', 'full_time', 'DB-001', '2018-07-09', ['salary', 88000, 'annual'], ['login' => ['hr_admin', 'payroll_admin']]],
                ['DB-003', 'Jasmine', 'Wright', 'female', 'Front Office Manager', 'Front Office', null, 'PHX', 'onsite', 'full_time', 'DB-001', '2019-04-15', ['salary', 72000, 'annual'], ['login' => ['manager']]],
                ['DB-004', 'Tyler', 'Nguyen', 'male', 'Front Desk Agent', 'Front Office', null, 'PHX', 'onsite', 'full_time', 'DB-003', '2023-05-01', ['hourly', 18.5, 'hourly', 40], ['login' => true]],
                ['DB-005', 'Maria', 'Gonzalez', 'female', 'Front Desk Agent', 'Front Office', null, 'PHX', 'onsite', 'full_time', 'DB-003', '2022-11-14', ['hourly', 18, 'hourly', 40], ['login' => true]],
                ['DB-006', 'Andre', 'Wilson', 'male', 'Night Auditor', 'Front Office', null, 'PHX', 'onsite', 'full_time', 'DB-003', '2021-08-23', ['hourly', 21, 'hourly', 40], [
                    'login' => true, 'items' => [['allowance', 'Night differential', 'fixed', 60, true]],
                ]],
                ['DB-007', 'Rosa', 'Jimenez', 'female', 'Executive Housekeeper', 'Housekeeping', null, 'PHX', 'onsite', 'full_time', 'DB-001', '2017-03-06', ['salary', 58000, 'annual'], ['login' => ['manager']]],
                ['DB-008', 'Ana', 'Lopez', 'female', 'Room Attendant', 'Housekeeping', null, 'PHX', 'onsite', 'part_time', 'DB-007', '2024-02-12', ['hourly', 16.25, 'hourly', 32], ['login' => true, 'hours' => 6.5]],
                ['DB-009', 'Brian', 'Kelly', 'male', 'Property Manager, Las Vegas', 'Management', null, 'LAS', 'onsite', 'full_time', 'DB-001', '2020-09-28', ['salary', 98000, 'annual'], ['login' => ['manager']]],
                ['DB-010', 'Destiny', 'Moore', 'female', 'Front Desk Agent', 'Front Office', null, 'LAS', 'onsite', 'full_time', 'DB-009', '2023-10-02', ['hourly', 19, 'hourly', 40], ['login' => true]],
                ['DB-011', 'Jordan', 'Bailey', 'male', 'Maintenance Engineer', 'Engineering', null, 'LAS', 'onsite', 'full_time', 'DB-009', '2022-01-17', ['hourly', 27, 'hourly', 40], [
                    'status' => ['ended', '-10 days', 'Dismissed: did not turn up for three scheduled shifts'],
                ]],
                ['DB-012', 'Kayla', 'Simmons', 'female', 'Room Attendant', 'Housekeeping', null, 'PHX', 'onsite', 'part_time', 'DB-007', '-6 days', ['hourly', 16, 'hourly', 30], ['onboarding' => true, 'hours' => 6]],
            ],
            'shifts' => [
                'Office' => ['09:00', '17:30', 30, 10, 10, '#315ee8', true],
                'Front desk AM' => ['07:00', '15:00', 30, 5, 5, '#16845b', false],
                'Front desk PM' => ['15:00', '23:00', 30, 5, 5, '#b06a00', false],
                'Night audit' => ['23:00', '07:00', 30, 10, 5, '#5b3cc4', false, false],
                'Housekeeping' => ['08:00', '16:30', 30, 10, 10, '#0e7490', false],
            ],
            'rotations' => ['Front desk 4 on, 3 off' => [['Front desk AM', 4], [null, 3], ['Front desk PM', 4], [null, 3]]],
            'assignments' => [
                ['DB-004', 'rotation', 'Front desk 4 on, 3 off', '-84 days', null],
                ['DB-005', 'rotation', 'Front desk 4 on, 3 off', '-80 days', null],
                ['DB-006', 'shift', 'Night audit', '-365 days', null],
                ['DB-007', 'shift', 'Housekeeping', '-365 days', null],
                ['DB-008', 'shift', 'Housekeeping', '-365 days', null],
                ['DB-010', 'shift', 'Front desk PM', '-200 days', null],
                ['DB-012', 'shift', 'Housekeeping', '-6 days', null],
            ],
            'shift_requests' => [
                ['DB-005', 'Front desk PM', 4, 2, 'approved', 'Swapping with Tyler for my son’s graduation.'],
                ['DB-004', 'Night audit', 9, 1, 'declined', 'Want to try the night audit shift.'],
            ],
            'hours_requests' => [['DB-008', 8, 7, 'approved', 'Taking the full-time room attendant position.']],
            'leave' => [
                'types' => [
                    ['Paid time off', 'AL', '#315ee8', true, true, 'manager', false, null],
                    ['Sick time', 'SL', '#c13d4b', true, true, 'manager', false, 3],
                ],
                'skip' => ['PL'],
                'policies' => [
                    ['AL', 'PTO', 10, 'monthly', 3],
                    ['SL', 'Earned paid sick time (Arizona)', 5, 'upfront', 0, 'applies_to' => ['locations' => ['PHX']]],
                    ['SL', 'Paid leave (Nevada)', 5, 'upfront', 0, 'applies_to' => ['locations' => ['LAS']]],
                ],
                'requests' => [
                    ['DB-004', 'AL', -25, 2, 'approved', 'Road trip to the Grand Canyon.'],
                    ['DB-005', 'AL', -200, 6, 'approved', 'Visiting family in Hermosillo.'],
                    ['DB-005', 'AL', 10, 5, 'pending', 'Christmas with family (one day unpaid is fine).'],
                    ['DB-006', 'SL', -4, 1, 'approved', 'Flu.'],
                    ['DB-008', 'AL', 5, 2, 'declined', 'Friend’s quinceañera.', ['comment' => 'We are fully booked that weekend; please pick another day.']],
                    ['DB-010', 'AL', -60, 3, 'approved', 'Moving apartments.'],
                    ['DB-007', 'UL', 30, 5, 'step1', 'Extra time with my mother after her surgery.'],
                    ['DB-003', 'AL', 15, 3, 'approved', 'Family visit in San Diego.'],
                    ['DB-009', 'AL', 50, 4, 'pending', 'Vacation in Hawaii.'],
                ],
            ],
            'attendance' => ['corrections' => [
                ['DB-006', 'fix_times', 2, '23:00', '07:10', 'approved', 'The terminal froze at the start of my shift.'],
                ['DB-007', 'missed_clock_out', 1, '08:00', '16:45', 'pending', 'Left in a hurry when my daughter’s school called.'],
                ['DB-010', 'missed_shift', 3, '15:00', '23:05', 'declined', 'Was covering the pool desk and forgot to clock in.'],
                ['DB-008', 'fix_times', 2, '08:00', '14:30', 'info', 'I started early to prepare the VIP suites.'],
            ]],
            'contractors' => [
                [
                    'kind' => 'supplier', 'name' => 'Sonoran Linen Supply', 'email' => 'billing@sonoranlinen.example', 'country' => 'US', 'currency' => 'USD', 'owner' => 'DB-007',
                    'contracts' => [['Linen and laundry service', '2025-01-01', '2026-12-31', '2026-12-01', 60, 'monthly', 6400, 'USD', 'active', 'Daily pickup at both properties.']],
                    'invoices' => [
                        [0, 'SLS-88312', '-3 days', '+27 days', 6400, 'pending_review', 'Linen service, November'],
                        [0, 'SLS-87990', '-33 days', '-3 days', 6820, 'approved', 'Linen service, October (extra conference load)'],
                        [0, 'SLS-87604', '-63 days', '-33 days', 6400, 'paid', 'Linen service, September', ['paid' => ['-35 days', 'ACH-SLS-0904', 'bank_transfer']]],
                    ],
                ],
                [
                    'kind' => 'person', 'name' => 'Ray Castillo', 'email' => 'bookings@djraycastillo.example', 'country' => 'US', 'currency' => 'USD', 'owner' => 'DB-001',
                    'notes' => 'DJ for the New Year’s Eve gala.',
                    'contracts' => [['New Year’s Eve gala DJ', '+32 days', '+33 days', null, null, 'fixed_fee', 2500, 'USD', 'draft', 'Awaiting signed rider.']],
                    'invoices' => [[0, 'RC-2026-NYE', '-1 days', '+31 days', 1250, 'draft', '50% deposit']],
                ],
            ],
            'invitations' => [['kayla.simmons@desertbloom.example', 'employee', 'DB-012', 'pending']],
            'subscription' => ['plan' => 'Growth', 'status' => 'active', 'starts' => '2025-06-01'],
        ];
    }
}
