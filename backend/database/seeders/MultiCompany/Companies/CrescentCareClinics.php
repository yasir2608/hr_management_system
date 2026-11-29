<?php

namespace Database\Seeders\MultiCompany\Companies;

use Database\Seeders\MultiCompany\Holidays;
use Database\Seeders\MultiCompany\SeedContext;

/**
 * Crescent Care Clinics: two private outpatient clinics in Manchester and Leeds.
 * Europe/London (daylight saving), GBP, Monday to Saturday.
 *
 * Covers: early/late fortnightly rota, clock-in limited to the clinic location, leave beyond the
 * balance sent to HR as an exception, annual leave policy with a 2025 and a 2026 version and a
 * part-time policy, compassionate and study leave, a long-term sick employee, a suspended login,
 * monthly payroll with a second review plus a weekly bank-staff group, Bacs bank file, SSO
 * configured but not switched on, a manager-then-HR chain for shift changes.
 */
final class CrescentCareClinics
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'name' => 'Crescent Care Clinics',
            'legal_name' => 'Crescent Care Clinics Ltd',
            'country' => 'GB',
            'domain' => 'crescentcare.example',
            'contact_email' => 'admin@crescentcare.example',
            'phone' => '+44 161 496 0321',
            'address' => ['12 Oxford Road', 'Manchester', 'Greater Manchester', 'M1 5QA'],
            'settings' => ['timezone' => 'Europe/London', 'currency' => 'GBP', 'work_days' => [1, 2, 3, 4, 5, 6], 'week_start_day' => 1, 'date_format' => 'd/m/Y'],
            'preferences' => [
                'leave_year_start_month' => 1, 'half_day_leave_allowed' => true, 'insufficient_balance_rule' => 'exception',
                'attendance_enabled' => true, 'attendance_started_on' => SeedContext::date('-40 days'),
                'attendance_restriction' => 'location', 'attendance_restriction_message' => 'Clock in when you are at your clinic.',
                'standard_hours_per_day' => 8, 'allow_multiple_clock_ins' => false, 'confirmed_at' => now()->subYear(),
            ],
            'sso' => [
                'protocol' => 'oidc', 'display_name' => 'Crescent Care Microsoft 365', 'email_domain' => 'crescentcare.example',
                'login_url' => 'https://login.microsoftonline.com/crescentcare.example/oauth2/v2.0/authorize', 'client_id' => 'b7d2f1a0-4c1e-4e2a-9f11-crescent0001',
                'is_enabled' => false, 'is_enforced' => false,
            ],
            'payroll' => [
                'countries' => ['GB'], 'primary' => 'GB',
                'settings' => ['GB' => [
                    'currency' => 'GBP', 'pay_frequency' => 'monthly', 'period_start_day' => 1, 'pay_date_rule' => 'last_working_day', 'input_cutoff_days' => 5,
                    'require_second_review' => true,
                    'employer_details' => ['paye_reference' => '120/CC44120', 'accounts_office_reference' => '120PC00441209', 'pension_provider' => 'Smart Pension', 'employment_allowance' => 'no'],
                ]],
                'groups' => [
                    ['name' => 'Clinic staff monthly', 'country_code' => 'GB'],
                    ['name' => 'Bank staff weekly', 'country_code' => 'GB', 'description' => 'Bank (locum) nurses paid weekly for shifts worked.', 'pay_frequency' => 'weekly', 'anchor_date' => '2026-01-05', 'pay_date_rule' => 'days_after_period_end', 'pay_date_offset_days' => 5, 'input_cutoff_days' => 2],
                ],
                'runs' => ['approved' => 2, 'current' => 'in_review'],
                'bank_format' => ['country' => 'GB', 'template' => 'uk_bacs_csv', 'name' => 'Barclays Bacs', 'settings' => [
                    'originator_name' => 'CRESCENT CARE', 'originator_sort_code' => '309634', 'originator_account_number' => '41762093', 'service_user_number' => '412345', 'payment_reference' => 'SALARY',
                ]],
            ],
            'locations' => [
                'MAN' => ['Manchester clinic', 'GB', 'Manchester', 'Greater Manchester', 'Europe/London', [53.4740, -2.2405, 150], '12 Oxford Road', 'M1 5QA'],
                'LDS' => ['Leeds clinic', 'GB', 'Leeds', 'West Yorkshire', 'Europe/London', [53.7997, -1.5492, 150], '40 Park Square East', 'LS1 2NE'],
            ],
            'departments' => [
                'Clinical leadership' => ['CLIN', null],
                'Nursing' => ['NUR', 'Clinical leadership'],
                'Therapies' => ['THER', 'Clinical leadership'],
                'Operations' => ['OPS', null],
                'Front desk' => ['DESK', 'Operations'],
            ],
            'teams' => ['Manchester nursing' => 'Nursing', 'Leeds nursing' => 'Nursing'],
            'holidays' => Holidays::england(),
            'roles' => [
                'clinic_lead' => ['Clinic lead', 'Leave and attendance for everyone at one clinic.', [
                    'employees.view', 'leave.requests.view', 'leave.approve', 'attendance.view', 'attendance.corrections.approve', 'reports.hr.view', 'self.*',
                ]],
            ],
            'people' => [
                ['CC-001', 'Priya', 'Raman', 'female', 'Clinical Director', 'Clinical leadership', null, 'MAN', 'onsite', 'full_time', null, '2014-09-01', ['salary', 118000, 'annual'], ['login' => ['owner'], 'preferred' => 'Dr Raman']],
                ['CC-002', 'Gareth', 'Hughes', 'male', 'Practice Manager', 'Operations', null, 'MAN', 'onsite', 'full_time', 'CC-001', '2016-03-14', ['salary', 62000, 'annual'], ['login' => ['hr_admin']]],
                ['CC-003', 'Joanne', 'Whitaker', 'female', 'Payroll and Finance Officer', 'Operations', null, 'LDS', 'hybrid', 'part_time', 'CC-002', '2019-05-07', ['salary', 24500, 'annual', 30], ['login' => ['payroll_admin'], 'hours' => 6]],
                ['CC-004', 'Aisha', 'Patel', 'female', 'Lead Nurse, Manchester', 'Nursing', 'Manchester nursing', 'MAN', 'onsite', 'full_time', 'CC-001', '2017-01-09', ['salary', 52000, 'annual'], ['login' => ['manager']]],
                ['CC-005', 'Daniel', 'Ogunleye', 'male', 'Staff Nurse', 'Nursing', 'Manchester nursing', 'MAN', 'onsite', 'full_time', 'CC-004', '2020-02-03', ['salary', 36500, 'annual'], [
                    'login' => true, 'starting_pay' => ['salary', 31000, 'annual'], 'changes' => [['pay', '2025-04-01', 34200, 'Band review'], ['pay', '2026-04-01', 36500, 'Annual pay award']],
                ]],
                ['CC-006', 'Megan', 'Clarke', 'female', 'Staff Nurse', 'Nursing', 'Manchester nursing', 'MAN', 'onsite', 'full_time', 'CC-004', '2021-10-18', ['salary', 35200, 'annual'], [
                    'login' => true, 'status' => ['on_leave', '-18 days', 'Long-term sickness absence; fit note to the end of December'],
                ]],
                ['CC-007', 'Tom', 'Fletcher', 'male', 'Lead Nurse, Leeds', 'Nursing', 'Leeds nursing', 'LDS', 'onsite', 'full_time', 'CC-001', '2018-06-25', ['salary', 51000, 'annual'], ['login' => ['manager']]],
                ['CC-008', 'Sofia', 'Rossi', 'female', 'Healthcare Assistant', 'Nursing', 'Leeds nursing', 'LDS', 'onsite', 'full_time', 'CC-007', '2022-08-01', ['hourly', 12.85, 'hourly', 37.5], ['login' => true, 'nationality' => 'IT']],
                ['CC-009', 'Liam', 'Doyle', 'male', 'Bank Nurse', 'Nursing', null, 'LDS', 'onsite', 'fixed_term', 'CC-007', '2024-11-04', ['hourly', 24.5, 'hourly', 22], [
                    'login' => true, 'membership' => 'suspended', 'group' => 'Bank staff weekly', 'hours' => 7.5, 'nationality' => 'IE',
                ]],
                ['CC-010', 'Hannah', 'Price', 'female', 'Receptionist', 'Front desk', null, 'MAN', 'onsite', 'part_time', 'CC-002', '2023-01-16', ['hourly', 12.6, 'hourly', 25], ['login' => true, 'hours' => 5]],
                ['CC-011', 'Ryan', 'Moss', 'male', 'Receptionist', 'Front desk', null, 'LDS', 'onsite', 'full_time', 'CC-002', '2023-09-04', ['hourly', 12.6, 'hourly', 37.5], [
                    'login' => true, 'status' => ['ended', '-60 days', 'Resigned: returning to university'],
                ]],
                ['CC-012', 'Chloe', 'Bennett', 'female', 'Physiotherapist', 'Therapies', null, 'MAN', 'onsite', 'full_time', 'CC-001', '-25 days', ['salary', 41000, 'annual'], ['login' => true]],
                ['CC-013', 'Oliver', 'Grant', 'male', 'Clinical Pharmacist', 'Therapies', null, 'LDS', 'onsite', 'full_time', 'CC-001', '-3 days', ['salary', 47000, 'annual'], ['onboarding' => true, 'missing' => ['tax']]],
            ],
            'scopes' => [['CC-007', 'clinic_lead', 'location', 'LDS', false]],
            'shifts' => [
                'Admin day' => ['09:00', '17:00', 45, 10, 10, '#315ee8', true],
                'Early' => ['07:30', '15:30', 30, 5, 5, '#16845b', false],
                'Late' => ['13:30', '21:30', 30, 5, 5, '#b06a00', false],
            ],
            'rotations' => ['Clinic early/late fortnightly' => [['Early', 7], ['Late', 7]]],
            'assignments' => [
                ['CC-004', 'shift', 'Early', '-120 days', null],
                ['CC-005', 'rotation', 'Clinic early/late fortnightly', '-70 days', null],
                ['CC-006', 'rotation', 'Clinic early/late fortnightly', '-63 days', null],
                ['CC-007', 'shift', 'Early', '-120 days', null],
                ['CC-008', 'rotation', 'Clinic early/late fortnightly', '-70 days', null],
                ['CC-009', 'shift', 'Late', '-200 days', '-30 days'],
            ],
            'approval_chains' => ['shift' => ['manager', 'role:hr_admin'], 'hours' => ['role:hr_admin']],
            'shift_requests' => [
                ['CC-005', 'Late', 6, 2, 'pending', 'Swapping with Megan’s cover so I can attend my daughter’s school play.'],
                ['CC-008', 'Early', 3, 1, 'step1', 'Hospital appointment in the late afternoon.'],
                ['CC-005', 'Admin day', 15, 1, 'declined', 'Would like an admin day for my revalidation paperwork.'],
            ],
            'hours_requests' => [
                ['CC-010', 6, 7, 'approved', 'Can cover the Saturday morning clinic as well.'],
                ['CC-003', 7.5, 10, 'declined', 'Would like to return to full-time hours.'],
            ],
            'leave' => [
                'types' => [
                    ['Compassionate leave', 'CP', '#7c3aed', true, false, 'hr', true, null],
                    ['Study leave', 'ST', '#0e7490', true, true, 'manager_then_hr', true, null],
                ],
                'policies' => [
                    ['AL', 'Annual leave 2025', 25, 'upfront', 5, 'series' => 'annual', 'from' => '2025-01-01', 'to' => '2026-01-01'],
                    ['AL', 'Annual leave', 27, 'upfront', 5, 'series' => 'annual', 'from' => '2026-01-01'],
                    ['AL', 'Annual leave (part-time)', 16, 'upfront', 3, 'applies_to' => ['types' => ['part_time']], 'from' => '2025-01-01'],
                    ['SL', 'Sick leave', 10, 'upfront', 0],
                    ['PL', 'Maternity leave', 130, 'upfront', 0],
                    ['ST', 'Study leave (nursing)', 5, 'upfront', 0, 'applies_to' => ['departments' => ['Nursing']]],
                ],
                'adjustments' => [
                    ['CC-005', 'AL', 2, 'carry_over', 'Carried over from 2025'],
                    ['CC-008', 'AL', -1, 'adjustment', 'Correction: half days taken in December 2025 recorded late'],
                ],
                'requests' => [
                    ['CC-006', 'SL', -18, 5, 'approved', 'Off sick; self-certified for the first week, fit note to follow.'],
                    ['CC-005', 'AL', -150, 10, 'approved', 'Family holiday in Lagos.'],
                    ['CC-005', 'AL', -100, 2, 'approved', 'Long weekend.'],
                    ['CC-005', 'AL', -55, 10, 'approved', 'Visiting family in London.'],
                    ['CC-005', 'AL', 30, 8, 'step1', 'Christmas with family in Lagos (flights booked).'],
                    ['CC-008', 'AL', -15, 3, 'approved', 'Half term with the kids.'],
                    ['CC-010', 'AL', 5, 1, 'pending', 'School nativity play.', ['half' => 'single']],
                    ['CC-012', 'AL', 12, 1, 'declined', 'Moving flat.'],
                    ['CC-004', 'ST', 40, 3, 'info', 'Advanced wound care course at Salford University.'],
                    ['CC-007', 'CP', -30, 2, 'approved', 'Funeral of my grandmother.'],
                    ['CC-002', 'AL', 20, 5, 'approved', 'Christmas break.'],
                    ['CC-003', 'AL', 10, 2, 'cancelled', 'Short break in York.'],
                    ['CC-009', 'UL', -45, 3, 'approved', 'Unpaid days to visit family in Cork.'],
                    ['CC-001', 'AL', 45, 5, 'pending', 'Skiing in February half term.'],
                    ['CC-011', 'AL', -120, 3, 'approved', 'Festival weekend.'],
                ],
            ],
            'attendance' => ['corrections' => [
                ['CC-010', 'missed_shift', 2, '09:00', '14:00', 'approved', 'My phone died; I signed the paper rota at reception.'],
                ['CC-012', 'missed_clock_out', 1, '09:00', '17:15', 'pending', 'Forgot to clock out after the evening clinic.'],
                ['CC-002', 'fix_times', 5, '08:30', '17:00', 'declined', 'Came in early for the CQC inspection prep.'],
                ['CC-003', 'fix_times', 3, '09:00', '15:00', 'info', 'Clocked in late because the Leeds terminal was offline.'],
            ]],
            'contractors' => [
                [
                    'kind' => 'supplier', 'name' => 'Northern Locum Partners', 'legal_name' => 'Northern Locum Partners Ltd', 'email' => 'invoices@northernlocum.example',
                    'phone' => '+44 113 496 0777', 'country' => 'GB', 'address' => '5 Wellington Place, Leeds LS1 4AP', 'owner' => 'CC-007', 'currency' => 'GBP',
                    'contacts' => [['Fiona Marsh', 'Bookings', 'bookings@northernlocum.example', '+44 7700 900412', true]],
                    'contracts' => [['Locum nursing cover', '2025-04-01', null, '2027-03-31', 28, 'hourly', 48, 'GBP', 'active', 'Agency nurses for sickness cover.']],
                    'invoices' => [
                        [0, 'NLP-10442', '-5 days', '+25 days', 1152, 'draft', '24 hours cover, Manchester'],
                        [0, 'NLP-10398', '-18 days', '+12 days', 2304, 'received', '48 hours cover, Manchester'],
                        [0, 'NLP-10311', '-40 days', '-10 days', 1728, 'approved', '36 hours cover, Leeds'],
                        [0, 'NLP-10250', '-70 days', '-40 days', 1440, 'paid', '30 hours cover, Leeds', ['paid' => ['-41 days', 'BACS-250907', 'bank_transfer']]],
                    ],
                ],
                [
                    'kind' => 'supplier', 'name' => 'Pennine Medical Waste', 'email' => 'accounts@penninewaste.example', 'country' => 'GB', 'currency' => 'GBP', 'status' => 'inactive',
                    'contracts' => [['Clinical waste collection', '2024-01-01', '-90 days', null, 60, 'monthly', 420, 'GBP', 'terminated', 'Terminated after missed collections; replaced in-house.']],
                    'invoices' => [[0, 'PMW-2291', '-100 days', '-70 days', 420, 'paid', 'Collections, August', ['paid' => ['-72 days', 'BACS-250818', 'bank_transfer']]]],
                ],
                [
                    'kind' => 'person', 'name' => 'Dr Samuel Adeyemi', 'email' => 's.adeyemi@gpsessions.example', 'country' => 'GB', 'currency' => 'GBP', 'owner' => 'CC-001',
                    'contracts' => [['Weekly GP sessions', '+14 days', '+194 days', '+150 days', 30, 'daily', 650, 'GBP', 'draft', 'Thursdays at the Manchester clinic, from January.']],
                ],
            ],
            'update_requests' => [
                ['CC-008', ['emergency_contact_name' => 'Marco Rossi', 'emergency_contact_relationship' => 'Husband', 'emergency_contact_phone' => '+44 7700 900188'], 'Got married!', 'pending', null],
                ['CC-005', ['address_line1' => '7 Wilmslow Road'], 'New address.', 'withdrawn', null],
            ],
            'invitations' => [
                ['oliver.grant@crescentcare.example', 'employee', 'CC-013', 'pending'],
                ['rota.coordinator@crescentcare.example', 'manager', null, 'expired'],
            ],
            'subscription' => ['plan' => 'Growth', 'status' => 'active', 'starts' => '2024-06-01'],
        ];
    }
}
