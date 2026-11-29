<?php

namespace Database\Seeders\MultiCompany\Companies;

use Database\Seeders\MultiCompany\Holidays;
use Database\Seeders\MultiCompany\SeedContext;

/**
 * Northfield Logistics: a third-party warehouse in Chicago with a cross-dock in Newark, NJ.
 * America/Chicago and America/New_York, USD, Monday to Friday.
 *
 * Covers: a day shift whose times changed three weeks ago (versioned shift), a graveyard shift
 * fixed to standard time, a day/swing weekly rotation, a two-step shift-change chain (manager,
 * then the manager's manager), working hours changes approved by one named person, clock-in
 * limited to the warehouse network, FMLA leave, state sick leave policies by location,
 * semi-monthly payroll with a generic bank CSV.
 */
final class NorthfieldLogistics
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'name' => 'Northfield Logistics',
            'legal_name' => 'Northfield Logistics Corp.',
            'country' => 'US',
            'domain' => 'northfieldlogistics.example',
            'contact_email' => 'hr@northfieldlogistics.example',
            'phone' => '+1 312-555-0110',
            'address' => ['2800 S Ashland Avenue', 'Chicago', 'IL', '60608'],
            'settings' => ['timezone' => 'America/Chicago', 'currency' => 'USD', 'work_days' => [1, 2, 3, 4, 5], 'week_start_day' => 7, 'date_format' => 'm/d/Y'],
            'preferences' => [
                'leave_year_start_month' => 1, 'half_day_leave_allowed' => true, 'insufficient_balance_rule' => 'block',
                'attendance_enabled' => true, 'attendance_started_on' => SeedContext::date('-45 days'),
                'attendance_restriction' => 'network', 'attendance_allowed_networks' => ['203.0.113.0/24', '198.51.100.0/24'],
                'attendance_restriction_message' => 'Use the time clock tablet or the warehouse Wi-Fi.', 'standard_hours_per_day' => 8,
                'allow_multiple_clock_ins' => false, 'confirmed_at' => now()->subMonths(14),
            ],
            'payroll' => [
                'countries' => ['US'], 'primary' => 'US',
                'settings' => ['US' => [
                    'currency' => 'USD', 'pay_frequency' => 'semi_monthly', 'pay_date_rule' => 'period_end', 'input_cutoff_days' => 3,
                    'employer_details' => ['ein' => '36-4410982', 'state_employer_ids' => 'IL 4410-982; NJ 410-118-002', 'suta_rate' => '3.4'],
                ]],
                'groups' => [['name' => 'Semi-monthly payroll', 'country_code' => 'US']],
                'runs' => ['approved' => 3, 'current' => 'calculated'],
                'bank_format' => ['country' => 'US', 'template' => 'generic_csv', 'name' => 'Bank CSV upload', 'settings' => ['payment_reference' => 'NORTHFIELD PAY']],
            ],
            'locations' => [
                'CHI' => ['Chicago warehouse', 'US', 'Chicago', 'IL', 'America/Chicago', [41.8435, -87.6656, 300], '2800 S Ashland Avenue', '60608'],
                'EWR' => ['Newark cross-dock', 'US', 'Newark', 'NJ', 'America/New_York', [40.7068, -74.1527, 300], '200 Doremus Avenue', '07105'],
            ],
            'departments' => [
                'Executive' => ['EXEC', null],
                'Warehouse Operations' => ['OPS', null],
                'Transport' => ['TRN', 'Warehouse Operations'],
                'Finance' => ['FIN', null],
                'Human Resources' => ['HR', null],
            ],
            'teams' => ['Inbound' => 'Warehouse Operations', 'Outbound' => 'Warehouse Operations'],
            'holidays' => Holidays::unitedStates(),
            'people' => [
                ['NL-001', 'Robert', 'Hayes', 'male', 'President', 'Executive', null, 'CHI', 'onsite', 'full_time', null, '2012-05-01', ['salary', 210000, 'annual'], ['login' => ['owner']]],
                ['NL-002', 'Denise', 'Carter', 'female', 'HR Director', 'Human Resources', null, 'CHI', 'onsite', 'full_time', 'NL-001', '2015-09-14', ['salary', 135000, 'annual'], ['login' => ['hr_admin']]],
                ['NL-003', 'Alan', 'Pierce', 'male', 'Controller', 'Finance', null, 'CHI', 'onsite', 'full_time', 'NL-001', '2014-02-03', ['salary', 128000, 'annual'], ['login' => ['payroll_admin']]],
                ['NL-004', 'Victor', 'Ramirez', 'male', 'Warehouse Operations Manager', 'Warehouse Operations', null, 'CHI', 'onsite', 'full_time', 'NL-001', '2013-07-22', ['salary', 112000, 'annual'], ['login' => ['manager']]],
                ['NL-005', 'Shanice', 'Jackson', 'female', 'Shift Supervisor', 'Warehouse Operations', 'Inbound', 'CHI', 'onsite', 'full_time', 'NL-004', '2017-04-10', ['hourly', 27, 'hourly', 40], ['login' => ['manager']]],
                ['NL-006', 'Pavel', 'Novak', 'male', 'Forklift Operator', 'Warehouse Operations', 'Inbound', 'CHI', 'onsite', 'full_time', 'NL-005', '2019-10-07', ['hourly', 22.5, 'hourly', 40], ['login' => true, 'nationality' => 'CZ']],
                ['NL-007', 'Marcus', 'Bell', 'male', 'Warehouse Associate', 'Warehouse Operations', 'Inbound', 'CHI', 'onsite', 'full_time', 'NL-005', '2021-03-15', ['hourly', 19, 'hourly', 40], ['login' => true]],
                ['NL-008', 'Linh', 'Tran', 'female', 'Warehouse Associate', 'Warehouse Operations', 'Outbound', 'CHI', 'onsite', 'full_time', 'NL-005', '2022-06-06', ['hourly', 19, 'hourly', 40], [
                    'login' => true, 'items' => [['allowance', 'Graveyard shift premium', 'fixed', 80, true]],
                ]],
                ['NL-009', 'Frank', 'DeLuca', 'male', 'Site Lead, Newark', 'Warehouse Operations', null, 'EWR', 'onsite', 'full_time', 'NL-004', '2016-11-28', ['salary', 82000, 'annual'], ['login' => ['manager']]],
                ['NL-010', 'Keisha', 'Thompson', 'female', 'Dispatcher', 'Transport', null, 'EWR', 'onsite', 'full_time', 'NL-009', '2020-01-21', ['hourly', 24, 'hourly', 40], ['login' => true]],
                ['NL-011', 'Tom', 'Kowalczyk', 'male', 'Warehouse Associate', 'Warehouse Operations', 'Outbound', 'EWR', 'onsite', 'full_time', 'NL-009', '2018-08-13', ['hourly', 18.75, 'hourly', 40], [
                    'login' => true, 'status' => ['on_leave', '-12 days', 'FMLA: knee surgery and recovery'],
                ]],
                ['NL-012', 'Gabriel', 'Silva', 'male', 'Warehouse Associate', 'Warehouse Operations', 'Inbound', 'CHI', 'onsite', 'full_time', 'NL-005', '-8 days', ['hourly', 18.5, 'hourly', 40], ['onboarding' => true, 'login' => true]],
            ],
            'shifts' => [
                'Day' => ['07:00', '15:30', 30, 5, 5, '#315ee8', true, true, 'versions' => [['-20 days', ['start_time' => '06:30', 'end_time' => '15:00']]]],
                'Swing' => ['15:30', '00:00', 30, 5, 5, '#b06a00', false],
                'Graveyard' => ['23:00', '07:30', 30, 10, 5, '#5b3cc4', false, false],
            ],
            'rotations' => ['Day / swing weekly' => [['Day', 7], ['Swing', 7]]],
            'assignments' => [
                ['NL-006', 'rotation', 'Day / swing weekly', '-77 days', null],
                ['NL-007', 'rotation', 'Day / swing weekly', '-70 days', null],
                ['NL-008', 'shift', 'Graveyard', '-150 days', null],
            ],
            'approval_chains' => ['shift' => ['manager', 'second_manager'], 'hours' => ['user:NL-002']],
            'shift_requests' => [
                ['NL-006', 'Day', 5, 2, 'approved', 'Daughter’s surgery; need to be home in the evenings.'],
                ['NL-007', 'Swing', 3, 1, 'step1', 'Court date in the morning.'],
                ['NL-008', 'Day', 10, 3, 'pending', 'Night classes cancelled for the holidays; would like day shifts.'],
            ],
            'hours_requests' => [['NL-010', 6, 7, 'approved', 'Going part-time to care for my father.']],
            'leave' => [
                'types' => [
                    ['Paid time off', 'AL', '#315ee8', true, true, 'manager', false, null],
                    ['FMLA leave', 'FM', '#9333ea', false, false, 'hr', true, null],
                ],
                'skip' => ['PL'],
                'policies' => [
                    ['AL', 'PTO', 12, 'upfront', 0],
                    ['SL', 'Paid leave (Illinois)', 5, 'upfront', 0, 'applies_to' => ['locations' => ['CHI']]],
                    ['SL', 'Earned sick leave (New Jersey)', 5, 'upfront', 0, 'applies_to' => ['locations' => ['EWR']]],
                ],
                'requests' => [
                    ['NL-011', 'FM', -12, 30, 'approved', 'Knee surgery and recovery; certification from Dr Patel attached to the HR file.'],
                    ['NL-006', 'AL', -45, 2, 'approved', 'Hunting trip.'],
                    ['NL-007', 'SL', -7, 1, 'approved', 'Back pain.'],
                    ['NL-008', 'AL', 6, 3, 'reassigned', 'Visiting my parents in Houston.'],
                    ['NL-010', 'AL', 12, 2, 'pending', 'Christmas shopping and errands.'],
                    ['NL-005', 'AL', -90, 5, 'approved', 'Family reunion in Atlanta.'],
                    ['NL-003', 'AL', 22, 3, 'approved', 'Year-end break before the audit.'],
                    ['NL-004', 'AL', 16, 2, 'declined', 'Long weekend.', ['comment' => 'Peak season; let us look at January.']],
                    ['NL-009', 'UL', 28, 2, 'info', 'Extra days around the holidays.'],
                ],
            ],
            'attendance' => ['corrections' => [
                ['NL-010', 'missed_shift', 2, '06:30', '15:00', 'pending', 'The Newark tablet was down all morning; signed the paper sheet.'],
                ['NL-005', 'fix_times', 3, '06:15', '15:00', 'approved', 'Came in early for the 6:15 trailer delivery.'],
                ['NL-009', 'missed_clock_out', 4, '06:30', '15:20', 'approved', 'Left for a carrier meeting and forgot to clock out.'],
                ['NL-012', 'fix_times', 1, '06:00', '15:00', 'declined', 'Arrived early for orientation.'],
            ]],
            'contractors' => [
                [
                    'kind' => 'supplier', 'name' => 'Midwest Temp Staffing', 'legal_name' => 'Midwest Temp Staffing Inc.', 'email' => 'billing@midwesttemp.example', 'country' => 'US',
                    'currency' => 'USD', 'owner' => 'NL-004', 'contacts' => [['Angela Ruiz', 'Branch manager', 'aruiz@midwesttemp.example', '+1 312-555-0144', true]],
                    'contracts' => [['Peak season temps', '-60 days', '+40 days', null, 7, 'hourly', 24, 'USD', 'active', 'Up to 10 temps a shift until the end of the year.']],
                    'invoices' => [
                        [0, 'MTS-55120', '-2 days', '+28 days', 11520, 'draft', 'Week 47 temps (480 hours)'],
                        [0, 'MTS-55002', '-9 days', '+21 days', 10560, 'received', 'Week 46 temps (440 hours)'],
                        [0, 'MTS-54871', '-16 days', '+14 days', 9600, 'pending_review', 'Week 45 temps (400 hours)'],
                        [0, 'MTS-54740', '-23 days', '+7 days', 8640, 'approved', 'Week 44 temps (360 hours)'],
                    ],
                ],
                [
                    'kind' => 'supplier', 'name' => 'Lakeshore Fleet Repair', 'email' => 'service@lakeshorefleet.example', 'country' => 'US', 'currency' => 'USD',
                    'contracts' => [['Forklift maintenance', '2025-01-01', '2026-12-31', '2026-11-15', 30, 'monthly', 1850, 'USD', 'active', 'Renewal under review.']],
                    'invoices' => [[0, 'LFR-3307', '-30 days', '-0 days', 1850, 'paid', 'Forklift maintenance, October', ['paid' => ['-3 days', 'CHK-20981', 'cheque']]]],
                ],
            ],
            'update_requests' => [['NL-007', ['emergency_contact_phone' => '+1 312-555-0177'], 'New number for my wife.', 'approved', null]],
            'subscription' => ['plan' => 'Growth', 'status' => 'active', 'starts' => '2025-01-01'],
        ];
    }
}
