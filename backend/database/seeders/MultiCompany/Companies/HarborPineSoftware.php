<?php

namespace Database\Seeders\MultiCompany\Companies;

use Database\Seeders\MultiCompany\Holidays;
use Database\Seeders\MultiCompany\SeedContext;

/**
 * Harbor & Pine Software: a US SaaS company in Seattle with an Austin support hub and remote
 * staff in New York. America/Los_Angeles, America/Chicago and America/New_York (all with
 * daylight saving), USD, Monday to Friday.
 *
 * Covers: biweekly US payroll (three approved runs, the current one calculated) with a NACHA
 * file, an outside bookkeeper as payroll administrator (also a member of Meridian Bridge, so she
 * sees the company picker), custom recruiter and team lead roles, sick time that needs no
 * approval, jury duty only HR can record, PTO accrued monthly, several clock-ins a day, a
 * relocation from Seattle to Austin, a layoff, parental leave, a reassigned approval.
 */
final class HarborPineSoftware
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'name' => 'Harbor & Pine Software',
            'legal_name' => 'Harbor & Pine Software, Inc.',
            'country' => 'US',
            'domain' => 'harborpine.example',
            'contact_email' => 'hello@harborpine.example',
            'phone' => '+1 206-555-0142',
            'address' => ['1200 Western Avenue, Suite 400', 'Seattle', 'WA', '98101'],
            'settings' => ['timezone' => 'America/Los_Angeles', 'currency' => 'USD', 'work_days' => [1, 2, 3, 4, 5], 'week_start_day' => 7, 'date_format' => 'm/d/Y'],
            'preferences' => [
                'leave_year_start_month' => 1, 'half_day_leave_allowed' => true, 'insufficient_balance_rule' => 'block',
                'attendance_enabled' => true, 'attendance_started_on' => SeedContext::date('-35 days'), 'attendance_restriction' => 'none',
                'standard_hours_per_day' => 8, 'allow_multiple_clock_ins' => true, 'confirmed_at' => now()->subMonths(8),
            ],
            'payroll' => [
                'countries' => ['US'], 'primary' => 'US',
                'settings' => ['US' => [
                    'currency' => 'USD', 'pay_frequency' => 'biweekly', 'anchor_date' => '2026-01-03', 'pay_date_rule' => 'days_after_period_end', 'pay_date_offset_days' => 6, 'input_cutoff_days' => 3,
                    'employer_details' => ['ein' => '91-4728301', 'state_employer_ids' => 'WA 604-118-772; TX 22-118877-1', 'suta_rate' => '1.2'],
                ]],
                'groups' => [['name' => 'US biweekly', 'country_code' => 'US']],
                'runs' => ['approved' => 3, 'current' => 'calculated'],
                'bank_format' => ['country' => 'US', 'template' => 'us_nacha_ach', 'name' => 'Wells Fargo ACH', 'settings' => [
                    'company_name' => 'HARBOR PINE SW', 'company_id' => '1914728301', 'odfi_routing_number' => '121000248', 'odfi_name' => 'WELLS FARGO BANK', 'entry_description' => 'PAYROLL',
                ]],
            ],
            'locations' => [
                'SEA' => ['Seattle HQ', 'US', 'Seattle', 'WA', 'America/Los_Angeles', [47.6062, -122.3321, 250], '1200 Western Avenue, Suite 400', '98101'],
                'AUS' => ['Austin support hub', 'US', 'Austin', 'TX', 'America/Chicago', [30.2672, -97.7431, 250], '600 Congress Avenue, Floor 12', '78701'],
                'NYC' => ['New York (remote)', 'US', 'New York', 'NY', 'America/New_York', [], 'Remote', '10001'],
            ],
            'departments' => [
                'Executive' => ['EXEC', null],
                'Engineering' => ['ENG', null],
                'Design' => ['DES', 'Engineering'],
                'Customer Support' => ['SUP', null],
                'People' => ['PPL', null],
            ],
            'teams' => ['Platform' => 'Engineering', 'Mobile' => 'Engineering', 'Tier 1 support' => 'Customer Support'],
            'holidays' => Holidays::unitedStates(),
            'roles' => [
                'recruiter' => ['Recruiter', 'Adds new hires and runs their onboarding.', ['employees.view', 'employees.manage', 'onboarding.manage', 'users.view', 'self.*']],
                'team_lead' => ['Team lead', 'Leave and attendance for one team.', ['employees.view', 'leave.requests.view', 'leave.approve', 'attendance.view', 'attendance.corrections.approve', 'self.*']],
            ],
            'members' => [
                ['email' => 'rachel.kim@ledgerlight.example', 'name' => 'Rachel Kim', 'roles' => ['payroll_admin'], 'joined' => '2025-07-01'],
            ],
            'people' => [
                ['HP-001', 'Marcus', 'Delgado', 'male', 'Chief Executive Officer', 'Executive', null, 'SEA', 'hybrid', 'full_time', null, '2018-03-05', ['salary', 245000, 'annual'], ['login' => ['owner']]],
                ['HP-002', 'Jenna', 'Whitfield', 'female', 'Head of People', 'People', null, 'SEA', 'hybrid', 'full_time', 'HP-001', '2019-06-10', ['salary', 165000, 'annual'], ['login' => ['hr_admin']]],
                ['HP-003', 'Arjun', 'Mehta', 'male', 'VP of Engineering', 'Engineering', null, 'SEA', 'hybrid', 'full_time', 'HP-001', '2018-09-17', ['salary', 230000, 'annual'], ['login' => ['manager']]],
                ['HP-004', 'Keiko', 'Tanaka', 'female', 'Engineering Manager', 'Engineering', 'Platform', 'SEA', 'hybrid', 'full_time', 'HP-003', '2020-01-13', ['salary', 198000, 'annual'], [
                    'login' => ['manager'], 'starting_title' => 'Senior Software Engineer', 'changes' => [['job', '2023-02-01', ['title' => 'Engineering Manager'], 'Promoted to manager']],
                ]],
                ['HP-005', 'Ben', 'Carter', 'male', 'Senior Software Engineer', 'Engineering', 'Platform', 'SEA', 'hybrid', 'full_time', 'HP-004', '2020-08-03', ['salary', 172000, 'annual'], [
                    'login' => true, 'changes' => [['location', '2025-03-03', 'AUS', 'hybrid', 'Relocated to Austin for family reasons'], ['pay', '2026-03-01', 172000, 'Annual review']],
                    'starting_pay' => ['salary', 158000, 'annual'],
                ]],
                ['HP-006', 'Lucía', 'Herrera', 'female', 'Software Engineer', 'Engineering', 'Platform', 'SEA', 'hybrid', 'full_time', 'HP-004', '-70 days', ['salary', 138000, 'annual'], ['login' => true, 'nationality' => 'MX']],
                ['HP-007', 'Devon', 'Brooks', 'male', 'Software Engineer', 'Engineering', 'Mobile', 'NYC', 'remote', 'full_time', 'HP-004', '2022-04-18', ['salary', 141000, 'annual'], [
                    'login' => true, 'status' => ['ended', '-40 days', 'Laid off: mobile team reduced'],
                ]],
                ['HP-008', 'Grace', 'Liu', 'female', 'Product Designer', 'Design', null, 'SEA', 'hybrid', 'full_time', 'HP-003', '2021-05-24', ['salary', 145000, 'annual'], [
                    'login' => true, 'status' => ['on_leave', '-10 days', 'Parental leave'],
                ]],
                ['HP-009', 'Omar', 'Haddad', 'male', 'Customer Support Lead', 'Customer Support', 'Tier 1 support', 'AUS', 'onsite', 'full_time', 'HP-001', '2019-11-04', ['salary', 98000, 'annual'], ['login' => ['manager']]],
                ['HP-010', 'Tasha', 'Reynolds', 'female', 'Support Specialist', 'Customer Support', 'Tier 1 support', 'AUS', 'onsite', 'full_time', 'HP-009', '2023-03-20', ['hourly', 28.5, 'hourly', 40], ['login' => true]],
                ['HP-011', 'Kevin', 'O\'Brien', 'male', 'Support Specialist', 'Customer Support', 'Tier 1 support', 'NYC', 'remote', 'part_time', 'HP-009', '2024-01-08', ['hourly', 26, 'hourly', 20], [
                    'login' => true, 'email' => 'kevin.obrien@harborpine.example',
                ]],
                ['HP-012', 'Nina', 'Kowalski', 'female', 'Recruiter', 'People', null, 'SEA', 'hybrid', 'full_time', 'HP-002', '2022-10-03', ['salary', 112000, 'annual'], ['login' => true]],
                ['HP-013', 'Ethan', 'Park', 'male', 'Data Engineer', 'Engineering', 'Platform', 'SEA', 'hybrid', 'full_time', 'HP-004', '-2 days', ['salary', 155000, 'annual'], ['onboarding' => true, 'missing' => ['bank', 'tax']]],
                ['HP-014', 'Rosa', 'Martinez', 'female', 'Office and Facilities Coordinator', 'People', null, 'SEA', 'onsite', 'full_time', 'HP-002', '2021-02-15', ['hourly', 31, 'hourly', 40], ['login' => true]],
            ],
            'scopes' => [
                ['HP-012', 'recruiter', 'company', null, false],
                ['HP-005', 'team_lead', 'team', 'Platform', false],
            ],
            'shifts' => [
                'Core hours' => ['09:00', '17:30', 30, 15, 15, '#315ee8', true],
                'Support early' => ['07:00', '15:30', 30, 5, 5, '#16845b', false],
            ],
            'assignments' => [
                ['HP-009', 'shift', 'Support early', '-180 days', null],
                ['HP-010', 'shift', 'Support early', '-180 days', null],
            ],
            'shift_requests' => [
                ['HP-010', 'Core hours', 5, 5, 'approved', 'Covering the core-hours queue while Kevin is out.'],
                ['HP-009', 'Core hours', 10, 1, 'cancelled', 'Quarterly planning day in the office.'],
            ],
            'hours_requests' => [['HP-011', 6, 14, 'pending', 'My kids are in school full days now.']],
            'leave' => [
                'types' => [
                    ['Paid time off', 'AL', '#315ee8', true, true, 'manager', false, null],
                    ['Sick time', 'SL', '#c13d4b', true, true, 'none', false, null],
                    ['Parental leave', 'PL', '#16845b', true, true, 'hr', true, null],
                    ['Jury duty', 'JD', '#64748b', true, false, 'none', false, null, 'hr_only'],
                    ['Volunteer day', 'VD', '#0e7490', true, true, 'manager', true, null],
                ],
                'policies' => [
                    ['AL', 'PTO', 15, 'monthly', 5],
                    ['SL', 'Sick time', 5, 'upfront', 0],
                    ['SL', 'Sick time (Washington)', 7, 'upfront', 0, 'applies_to' => ['locations' => ['SEA']]],
                    ['PL', 'Parental leave', 60, 'upfront', 0],
                    ['VD', 'Volunteer days', 2, 'upfront', 0],
                ],
                'adjustments' => [['HP-005', 'AL', 3, 'carry_over', 'Carried over from 2025']],
                'requests' => [
                    ['HP-008', 'PL', -10, 40, 'approved', 'Birth of our son.'],
                    ['HP-005', 'AL', -200, 5, 'approved', 'Trip to Japan.'],
                    ['HP-005', 'AL', 18, 3, 'pending', 'Holidays with family in Ohio.'],
                    ['HP-006', 'AL', 3, 2, 'declined', 'Friend’s wedding in Austin.', ['comment' => 'That is release week; could you take the Monday and Tuesday after?']],
                    ['HP-010', 'SL', -6, 1, 'approved', 'Migraine.'],
                    ['HP-011', 'SL', -20, 1, 'approved', 'Doctor’s appointment.', ['half' => 'single']],
                    ['HP-010', 'JD', -16, 2, 'approved', 'Jury service, Travis County court.'],
                    ['HP-009', 'AL', -30, 3, 'approved', 'Visiting family in Dearborn.'],
                    ['HP-014', 'UL', 25, 2, 'info_answered', 'Extra days for my sister’s wedding in Puerto Rico.'],
                    ['HP-012', 'VD', 9, 1, 'approved', 'Habitat for Humanity build day.'],
                    ['HP-004', 'AL', 24, 5, 'reassigned', 'Holiday in Mexico City.'],
                    ['HP-002', 'AL', -60, 2, 'approved', 'Long weekend at the coast.'],
                    ['HP-003', 'AL', 20, 4, 'pending', 'Skiing in Whistler.'],
                    ['HP-007', 'AL', -90, 3, 'approved', 'Labor Day trip.'],
                ],
            ],
            'attendance' => ['corrections' => [
                ['HP-006', 'missed_shift', 3, '09:00', '17:30', 'approved', 'Laptop was being re-imaged so I could not open the clock page.'],
                ['HP-014', 'fix_times', 2, '08:30', '17:00', 'pending', 'Came in early to let the HVAC engineer in.'],
                ['HP-010', 'missed_clock_out', 4, '07:00', '15:30', 'approved', 'Forgot to clock out after the shift handover.'],
                ['HP-012', 'fix_times', 6, '09:00', '18:30', 'declined', 'Stayed late for candidate interviews.'],
            ]],
            'contractor_fields' => [
                ['w9_on_file', 'W-9 on file', 'select', ['yes', 'no'], true],
                ['po_number', 'PO number', 'text', null, false],
            ],
            'contractors' => [
                [
                    'kind' => 'supplier', 'name' => 'Cascadia Cloud Consulting', 'legal_name' => 'Cascadia Cloud Consulting LLC', 'email' => 'ar@cascadiacloud.example',
                    'phone' => '+1 425-555-0190', 'country' => 'US', 'address' => '500 108th Ave NE, Bellevue, WA 98004', 'owner' => 'HP-003', 'currency' => 'USD',
                    'custom' => ['w9_on_file' => 'yes', 'po_number' => 'PO-2026-014'],
                    'contacts' => [['Ryan Holt', 'Engagement lead', 'ryan@cascadiacloud.example', '+1 425-555-0191', true]],
                    'contracts' => [['Database migration to Aurora', '-120 days', '+60 days', '+30 days', 14, 'hourly', 185, 'USD', 'active', 'Capped at 600 hours.']],
                    'invoices' => [
                        [0, 'CCC-2026-118', '-6 days', '+24 days', 14800, 'pending_review', '80 hours, November'],
                        [0, 'CCC-2026-104', '-36 days', '-6 days', 22200, 'approved', '120 hours, October'],
                        [0, 'CCC-2026-091', '-66 days', '-36 days', 18500, 'paid', '100 hours, September', ['paid' => ['-38 days', 'ACH-0930-118', 'bank_transfer']]],
                    ],
                ],
                [
                    'kind' => 'person', 'name' => 'Priya Natarajan', 'email' => 'priya@natarajan.example', 'country' => 'US', 'currency' => 'USD', 'owner' => 'HP-003',
                    'custom' => ['w9_on_file' => 'yes'],
                    'contracts' => [['Brand refresh', '2026-03-01', '2026-06-30', null, 7, 'fixed_fee', 12000, 'USD', 'ended', 'Logo, type and colour system.']],
                    'invoices' => [[0, 'PN-007', '2026-07-02', '2026-07-30', 12000, 'paid', 'Brand refresh, final milestone', ['paid' => ['2026-07-20', 'ACH-0720-007', 'bank_transfer']]]],
                ],
                [
                    'kind' => 'supplier', 'name' => 'Kraków Dev House', 'legal_name' => 'Kraków Dev House sp. z o.o.', 'email' => 'finance@krakowdev.example', 'country' => 'PL',
                    'currency' => 'EUR', 'owner' => 'HP-004', 'custom' => ['w9_on_file' => 'no'],
                    'contracts' => [['Mobile app maintenance', '-30 days', null, '+150 days', 30, 'monthly', 9500, 'EUR', 'active', 'Took over after the mobile team was reduced.']],
                    'invoices' => [[0, 'KDH/11/2026', '-2 days', '+28 days', 9500, 'received', 'Mobile maintenance, November 2026']],
                ],
            ],
            'update_requests' => [
                ['HP-005', ['preferred_name' => 'Benny'], null, 'approved', 'Done.'],
                ['HP-006', ['personal_email' => 'lucia.herrera@mailbox.example'], 'Changed personal email.', 'pending', null],
            ],
            'invitations' => [
                ['ethan.park@harborpine.example', 'employee', 'HP-013', 'pending'],
                ['contractor.access@harborpine.example', 'employee', null, 'revoked'],
            ],
            'subscription' => ['plan' => 'Scale', 'status' => 'active', 'starts' => '2025-07-01', 'price' => 58],
        ];
    }
}
