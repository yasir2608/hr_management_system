<?php

namespace Database\Seeders\MultiCompany\Companies;

use Database\Seeders\MultiCompany\Holidays;
use Database\Seeders\MultiCompany\SeedContext;

/**
 * Meridian Bridge Consulting: a management consultancy with its head office in New York and
 * teams in London and Lahore. America/New_York, Europe/London and Asia/Karachi; USD, GBP and
 * PKR; Monday to Friday.
 *
 * Covers: three payroll countries and groups with current runs (Pakistan's 2026–27 periods flag
 * unconfirmed tax figures for review), leave policies per country of employment, leave beyond the balance sent to HR as
 * an exception, two outside payroll administrators who also belong to other companies (company
 * picker), paternity leave, a late shift for US client cover from Lahore, holidays for three
 * countries by location.
 */
final class MeridianBridgeConsulting
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'name' => 'Meridian Bridge Consulting',
            'legal_name' => 'Meridian Bridge Consulting Group, Inc.',
            'country' => 'US',
            'domain' => 'meridianbridge.example',
            'contact_email' => 'contact@meridianbridge.example',
            'phone' => '+1 212-555-0163',
            'address' => ['350 Fifth Avenue, Floor 41', 'New York', 'NY', '10118'],
            'settings' => ['timezone' => 'America/New_York', 'currency' => 'USD', 'work_days' => [1, 2, 3, 4, 5], 'week_start_day' => 1, 'date_format' => 'Y-m-d'],
            'preferences' => [
                'leave_year_start_month' => 1, 'half_day_leave_allowed' => true, 'insufficient_balance_rule' => 'exception',
                'attendance_enabled' => true, 'attendance_started_on' => SeedContext::date('-30 days'), 'attendance_restriction' => 'none',
                'standard_hours_per_day' => 8, 'allow_multiple_clock_ins' => false, 'confirmed_at' => now()->subMonths(11),
            ],
            'payroll' => [
                'countries' => ['US', 'GB', 'PK'], 'primary' => 'US',
                'settings' => [
                    'US' => ['currency' => 'USD', 'pay_frequency' => 'monthly', 'period_start_day' => 1, 'pay_date_rule' => 'last_working_day', 'input_cutoff_days' => 4,
                        'employer_details' => ['ein' => '13-6620417', 'state_employer_ids' => 'NY 66-20417', 'suta_rate' => '4.1']],
                    'GB' => ['currency' => 'GBP', 'pay_frequency' => 'monthly', 'period_start_day' => 1, 'pay_date_rule' => 'fixed_day', 'pay_day' => 25, 'input_cutoff_days' => 5,
                        'employer_details' => ['paye_reference' => '961/MB40721', 'accounts_office_reference' => '961PM00407219', 'pension_provider' => 'Aviva', 'employment_allowance' => 'no']],
                    'PK' => ['currency' => 'PKR', 'pay_frequency' => 'monthly', 'period_start_day' => 1, 'pay_date_rule' => 'last_working_day', 'input_cutoff_days' => 3,
                        'employer_details' => ['employer_ntn' => '5520193-7', 'eobi_employer_number' => 'EOBI-LHR-031455']],
                ],
                'groups' => [
                    ['name' => 'US monthly', 'country_code' => 'US'],
                    ['name' => 'UK monthly', 'country_code' => 'GB'],
                    ['name' => 'Pakistan monthly', 'country_code' => 'PK'],
                ],
                'runs' => ['approved' => 2, 'current' => 'draft'],
            ],
            'locations' => [
                'NYC' => ['New York head office', 'US', 'New York', 'NY', 'America/New_York', [40.7484, -73.9857, 150], '350 Fifth Avenue, Floor 41', '10118'],
                'LON' => ['London office', 'GB', 'London', 'Greater London', 'Europe/London', [51.5155, -0.0922, 150], '1 Poultry', 'EC2R 8EJ'],
                'LHE' => ['Lahore delivery centre', 'PK', 'Lahore', 'Punjab', 'Asia/Karachi', [31.4697, 74.2728, 150], 'Arfa Software Technology Park, Ferozepur Road', '54000'],
            ],
            'departments' => [
                'Leadership' => ['LEAD', null],
                'Consulting' => ['CONS', null],
                'Delivery' => ['DLV', null],
                'Talent' => ['TAL', null],
            ],
            'holidays' => [...Holidays::unitedStates('NYC'), ...Holidays::england('LON'), ...Holidays::pakistan('LHE')],
            'members' => [
                ['email' => 'rachel.kim@ledgerlight.example', 'name' => 'Rachel Kim', 'roles' => ['payroll_admin'], 'joined' => '2025-09-01'],
                ['email' => 'fatima.zahra@ledgerpk.example', 'name' => 'Fatima Zahra', 'roles' => ['payroll_admin'], 'joined' => '2026-01-15'],
            ],
            'people' => [
                ['MB-001', 'Victoria', 'Chen', 'female', 'Managing Director', 'Leadership', null, 'NYC', 'hybrid', 'full_time', null, '2011-04-04', ['salary', 260000, 'annual'], ['login' => ['owner']]],
                ['MB-002', 'Daniel', 'Brennan', 'male', 'Head of Talent', 'Talent', null, 'NYC', 'hybrid', 'full_time', 'MB-001', '2016-10-17', ['salary', 150000, 'annual'], ['login' => ['hr_admin']]],
                ['MB-003', 'Sophie', 'Lindqvist', 'female', 'Principal, London', 'Consulting', null, 'LON', 'hybrid', 'full_time', 'MB-001', '2015-06-01', ['salary', 115000, 'annual'], ['login' => ['manager'], 'nationality' => 'SE']],
                ['MB-004', 'Harriet', 'Cole', 'female', 'Consultant', 'Consulting', null, 'LON', 'hybrid', 'full_time', 'MB-003', '2022-09-12', ['salary', 68000, 'annual'], ['login' => true]],
                ['MB-005', 'James', 'Whitlock', 'male', 'Senior Consultant', 'Consulting', null, 'LON', 'hybrid', 'full_time', 'MB-003', '2020-01-20', ['salary', 82000, 'annual'], [
                    'login' => true, 'starting_title' => 'Consultant', 'starting_pay' => ['salary', 61000, 'annual'],
                    'changes' => [['job', '2025-07-01', ['title' => 'Senior Consultant'], 'Promotion'], ['pay', '2025-07-01', 78000, 'Promotion'], ['pay', '2026-07-01', 82000, 'Annual review']],
                ]],
                ['MB-006', 'Raza', 'Hussain', 'male', 'Delivery Lead, Lahore', 'Delivery', null, 'LHE', 'onsite', 'full_time', 'MB-001', '2018-03-12', ['salary', 650000, 'monthly'], ['login' => ['manager']]],
                ['MB-007', 'Mehwish', 'Tariq', 'female', 'Analyst', 'Delivery', null, 'LHE', 'onsite', 'full_time', 'MB-006', '2022-02-07', ['salary', 260000, 'monthly'], ['login' => true]],
                ['MB-008', 'Hamid', 'Ali', 'male', 'Analyst', 'Delivery', null, 'LHE', 'hybrid', 'full_time', 'MB-006', '2023-07-03', ['salary', 240000, 'monthly'], ['login' => true]],
                ['MB-009', 'Natalie', 'Brooks', 'female', 'Engagement Manager', 'Consulting', null, 'NYC', 'hybrid', 'full_time', 'MB-001', '2017-08-14', ['salary', 165000, 'annual'], ['login' => ['manager']]],
                ['MB-010', 'Owen', 'Fitzgerald', 'male', 'Consultant', 'Consulting', null, 'NYC', 'hybrid', 'full_time', 'MB-009', '2021-04-19', ['salary', 112000, 'annual'], [
                    'login' => true, 'status' => ['on_leave', '-7 days', 'Paternity leave'],
                ]],
                ['MB-011', 'Priya', 'Sood', 'female', 'Associate', 'Consulting', null, 'NYC', 'hybrid', 'full_time', 'MB-009', '-40 days', ['salary', 98000, 'annual'], ['login' => true]],
                ['MB-012', 'Lauren', 'Mitchell', 'female', 'Consultant', 'Consulting', null, 'NYC', 'hybrid', 'full_time', 'MB-009', '2020-11-02', ['salary', 118000, 'annual'], [
                    'login' => true, 'status' => ['ended', '-50 days', 'Resigned: joined a client'],
                ]],
                ['MB-013', 'Usman', 'Farooq', 'male', 'Associate', 'Delivery', null, 'LHE', 'onsite', 'full_time', 'MB-006', '-4 days', ['salary', 150000, 'monthly'], ['onboarding' => true, 'missing' => ['bank']]],
            ],
            'shifts' => [
                'Office' => ['09:00', '17:30', 30, 15, 15, '#315ee8', true],
                'Late client cover' => ['12:00', '20:30', 30, 15, 15, '#5b3cc4', false],
            ],
            'assignments' => [['MB-007', 'shift', 'Late client cover', '-90 days', null]],
            'shift_requests' => [['MB-008', 'Late client cover', 4, 5, 'approved', 'Covering the New York client’s morning stand-ups next week.']],
            'hours_requests' => [['MB-005', 7, 21, 'pending', 'Compressed hours to pick up my son from school.']],
            'leave' => [
                'policies' => [
                    ['AL', 'Paid time off (US)', 15, 'upfront', 5, 'applies_to' => ['countries' => ['US']]],
                    ['AL', 'Annual leave (UK)', 25, 'upfront', 5, 'applies_to' => ['countries' => ['GB']]],
                    ['AL', 'Annual leave (Pakistan)', 18, 'upfront', 5, 'applies_to' => ['countries' => ['PK']]],
                    ['SL', 'Sick leave (US)', 5, 'upfront', 0, 'applies_to' => ['countries' => ['US']]],
                    ['SL', 'Sick leave (UK)', 10, 'upfront', 0, 'applies_to' => ['countries' => ['GB']]],
                    ['SL', 'Sick leave (Pakistan)', 8, 'upfront', 0, 'applies_to' => ['countries' => ['PK']]],
                    ['PL', 'Parental leave', 60, 'upfront', 0],
                ],
                'adjustments' => [['MB-004', 'AL', 2, 'carry_over', 'Carried over from 2025']],
                'requests' => [
                    ['MB-010', 'PL', -7, 10, 'approved', 'Birth of our daughter.'],
                    ['MB-004', 'AL', -80, 5, 'approved', 'Holiday in Croatia.'],
                    ['MB-005', 'AL', 15, 5, 'pending', 'Christmas in Yorkshire.'],
                    ['MB-007', 'AL', -35, 3, 'approved', 'Cousin’s wedding in Sialkot.'],
                    ['MB-008', 'SL', -10, 1, 'approved', 'Food poisoning.'],
                    ['MB-011', 'AL', 9, 5, 'step1', 'Trip home to Toronto for the holidays.'],
                    ['MB-009', 'AL', 20, 5, 'approved', 'Year-end break.'],
                    ['MB-003', 'AL', 30, 5, 'info', 'Christmas in Stockholm.'],
                    ['MB-006', 'AL', -120, 5, 'approved', 'Family holiday in Swat.'],
                    ['MB-002', 'AL', 45, 3, 'declined', 'Long weekend.', ['comment' => 'That is the week of the partner offsite; please pick other dates.']],
                    ['MB-012', 'AL', -140, 2, 'approved', 'Moving apartments.'],
                ],
            ],
            'attendance' => ['corrections' => [
                ['MB-008', 'missed_shift', 3, '09:00', '17:30', 'approved', 'At the client site in Gulberg all day.'],
                ['MB-004', 'missed_clock_out', 1, '09:00', '18:00', 'pending', 'Went straight to the client dinner.'],
                ['MB-011', 'fix_times', 2, '08:00', '17:30', 'declined', 'Early train to the client in Stamford.'],
                ['MB-005', 'fix_times', 5, '09:00', '19:00', 'info', 'Stayed late to finish the board pack.'],
            ]],
            'contractors' => [
                [
                    'kind' => 'supplier', 'name' => 'Atlas Research Group', 'legal_name' => 'Atlas Research Group LLC', 'email' => 'ap@atlasresearch.example', 'country' => 'US',
                    'currency' => 'USD', 'owner' => 'MB-009',
                    'contracts' => [['Market sizing study', '-50 days', '+10 days', null, 14, 'fixed_fee', 36000, 'USD', 'active', 'Two milestones.']],
                    'invoices' => [[0, 'ARG-6121', '-20 days', '+10 days', 18000, 'pending_review', 'Milestone 1: interviews complete']],
                ],
                [
                    'kind' => 'person', 'name' => 'Eleanor Voss', 'email' => 'eleanor@voss.example', 'country' => 'GB', 'currency' => 'GBP', 'owner' => 'MB-003',
                    'contracts' => [['Interim operations adviser', '-100 days', '-10 days', null, 14, 'daily', 750, 'GBP', 'ended', null]],
                    'invoices' => [[0, 'EV-2026-09', '-12 days', '+18 days', 9000, 'approved', '12 days, final month']],
                ],
                [
                    'kind' => 'supplier', 'name' => 'Lahore Translation Bureau', 'email' => 'info@lahoretranslation.example', 'country' => 'PK', 'currency' => 'PKR', 'owner' => 'MB-006',
                    'contracts' => [['Urdu translation of survey', '-25 days', null, null, null, 'fixed_fee', 85000, 'PKR', 'active', null]],
                    'invoices' => [[0, 'LTB-118', '-5 days', '+10 days', 85000, 'received', 'Survey translation']],
                ],
            ],
            'invitations' => [['usman.farooq@meridianbridge.example', 'employee', 'MB-013', 'pending']],
            'subscription' => ['plan' => 'Scale', 'status' => 'active', 'starts' => '2024-10-01'],
        ];
    }
}
