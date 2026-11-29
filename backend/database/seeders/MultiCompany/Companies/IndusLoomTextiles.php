<?php

namespace Database\Seeders\MultiCompany\Companies;

use Database\Seeders\MultiCompany\Holidays;
use Database\Seeders\MultiCompany\PeopleBuilder;
use Database\Seeders\MultiCompany\SeedContext;

/**
 * Indus Loom Textiles: a Pakistani weaving mill (Faisalabad) with a Lahore head office and a
 * Karachi export desk. Asia/Karachi (no daylight saving), PKR, six-day week.
 *
 * Covers: three-shift weekly rotation and a fixed night shift, clock-in limited to the company
 * network, unpaid days when leave runs past the balance, casual and Hajj leave, maternity leave
 * (employee on leave), an employee who left, a new starter onboarding with a pending invitation,
 * a future-dated promotion, Pakistani payroll approved for May and June 2026 (the 2026–27 tax
 * rules are not loaded yet, so newer periods are blocked), an IBFT bank file, contractors.
 */
final class IndusLoomTextiles
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'name' => 'Indus Loom Textiles',
            'legal_name' => 'Indus Loom Textiles (Private) Limited',
            'country' => 'PK',
            'domain' => 'indusloom.example',
            'contact_email' => 'info@indusloom.example',
            'phone' => '+92 42 3577 1200',
            'address' => ['14-B Gulberg III', 'Lahore', 'Punjab', '54660'],
            'settings' => ['timezone' => 'Asia/Karachi', 'currency' => 'PKR', 'work_days' => [1, 2, 3, 4, 5, 6], 'week_start_day' => 1, 'date_format' => 'd/m/Y'],
            'preferences' => [
                'leave_year_start_month' => 1, 'half_day_leave_allowed' => true, 'insufficient_balance_rule' => 'allow_unpaid',
                'attendance_enabled' => true, 'attendance_started_on' => SeedContext::date('-42 days'),
                'attendance_restriction' => 'network', 'attendance_allowed_networks' => ['203.0.113.0/24'],
                'attendance_restriction_message' => 'Clock in from the mill or office network.', 'standard_hours_per_day' => 8,
                'allow_multiple_clock_ins' => false, 'confirmed_at' => now()->subMonths(10),
            ],
            'payroll' => [
                'countries' => ['PK'], 'primary' => 'PK',
                'settings' => ['PK' => [
                    'currency' => 'PKR', 'pay_frequency' => 'monthly', 'period_start_day' => 1, 'pay_date_rule' => 'last_working_day', 'input_cutoff_days' => 3,
                    'employer_details' => ['employer_ntn' => '4412873-6', 'eobi_employer_number' => 'EOBI-FSD-021877', 'social_security_number' => 'PESSI-FSD-55102'],
                ]],
                'groups' => [
                    ['name' => 'Head office monthly', 'country_code' => 'PK', 'description' => 'Lahore and Karachi staff.'],
                    ['name' => 'Mill monthly', 'country_code' => 'PK', 'description' => 'Faisalabad mill staff, paid on the 1st working day after month end.', 'pay_frequency' => 'monthly', 'pay_date_rule' => 'days_after_period_end', 'pay_date_offset_days' => 1, 'input_cutoff_days' => 2],
                ],
                'runs' => ['approved' => 2, 'current' => 'draft'],
                'bank_format' => ['country' => 'PK', 'template' => 'pk_ibft_csv', 'name' => 'HBL bulk IBFT', 'settings' => [
                    'company_name' => 'Indus Loom Textiles', 'debit_iban' => PeopleBuilder::pakistaniIban('HABB0012457800361145'), 'payment_purpose' => 'Salary',
                ]],
            ],
            'locations' => [
                'LHR' => ['Lahore head office', 'PK', 'Lahore', 'Punjab', 'Asia/Karachi', [31.5204, 74.3587, 200], '14-B Gulberg III', '54660'],
                'FSD' => ['Faisalabad mill', 'PK', 'Faisalabad', 'Punjab', 'Asia/Karachi', [31.4504, 73.1350, 400], 'Plot 22, Sargodha Road Industrial Estate', '38000'],
                'KHI' => ['Karachi export office', 'PK', 'Karachi', 'Sindh', 'Asia/Karachi', [24.8607, 67.0011, 200], 'Office 802, Dolmen City, Clifton', '75600'],
            ],
            'departments' => [
                'Leadership' => ['LEAD', null],
                'People' => ['HR', null],
                'Finance' => ['FIN', null],
                'Production' => ['PROD', null],
                'Quality' => ['QA', 'Production'],
                'Sales & Export' => ['EXP', null],
            ],
            'teams' => ['Weaving' => 'Production', 'Maintenance' => 'Production'],
            'holidays' => Holidays::pakistan(),
            'roles' => [
                'shift_supervisor' => ['Shift supervisor', 'Runs a production team: attendance, shifts and corrections for that team.', [
                    'employees.view', 'attendance.view', 'attendance.shifts.manage', 'attendance.corrections.approve', 'leave.requests.view', 'self.*',
                ]],
            ],
            'people' => [
                // [number, first, last, gender, title, department, team, location, arrangement, type, manager, start, pay, extras]
                ['IL-001', 'Tariq', 'Mahmood', 'male', 'Managing Director', 'Leadership', null, 'LHR', 'onsite', 'full_time', null, '2009-04-01', ['salary', 1500000, 'monthly'], [
                    'login' => ['owner'], 'items' => [['allowance', 'Fuel allowance', 'fixed', 60000, true]],
                ]],
                ['IL-002', 'Saima', 'Rauf', 'female', 'Head of People', 'People', null, 'LHR', 'onsite', 'full_time', 'IL-001', '2015-08-17', ['salary', 520000, 'monthly'], ['login' => ['hr_admin']]],
                ['IL-003', 'Kamran', 'Akhtar', 'male', 'Finance Manager', 'Finance', null, 'LHR', 'onsite', 'full_time', 'IL-001', '2013-02-04', ['salary', 480000, 'monthly'], ['login' => ['payroll_admin']]],
                ['IL-004', 'Naveed', 'Iqbal', 'male', 'Mill Manager', 'Production', null, 'FSD', 'onsite', 'full_time', 'IL-001', '2011-06-13', ['salary', 650000, 'monthly'], [
                    'login' => ['manager'], 'group' => 'Mill monthly', 'items' => [['allowance', 'Conveyance allowance', 'fixed', 25000, true]],
                ]],
                ['IL-005', 'Rukhsana', 'Bibi', 'female', 'Shift Supervisor – Weaving', 'Production', 'Weaving', 'FSD', 'onsite', 'full_time', 'IL-004', '2016-01-11', ['salary', 145000, 'monthly'], [
                    'login' => ['manager'], 'group' => 'Mill monthly', 'starting_title' => 'Loom Operator', 'starting_pay' => ['salary', 58000, 'monthly'],
                    'changes' => [['job', '2021-01-04', ['title' => 'Shift Supervisor – Weaving'], 'Promoted to supervisor'], ['pay', '2021-01-04', 120000, 'Promotion'], ['pay', '2026-01-01', 145000, 'Annual increment']],
                    'items' => [['deduction', 'Staff loan repayment', 'fixed', 10000, true, '2026-03-01', '2027-02-28', 'PKR 120,000 loan over 12 months']],
                ]],
                ['IL-006', 'Asif', 'Ali', 'male', 'Loom Operator', 'Production', 'Weaving', 'FSD', 'onsite', 'full_time', 'IL-005', '2019-03-04', ['salary', 62000, 'monthly'], [
                    'login' => true, 'group' => 'Mill monthly', 'starting_pay' => ['salary', 52000, 'monthly'], 'changes' => [['pay', '2026-01-01', 62000, 'Annual increment']],
                    'items' => [['allowance', 'Shift allowance', 'fixed', 5000, true]],
                ]],
                ['IL-007', 'Shahid', 'Hussain', 'male', 'Loom Operator', 'Production', 'Weaving', 'FSD', 'onsite', 'full_time', 'IL-005', '2020-09-14', ['salary', 60000, 'monthly'], ['group' => 'Mill monthly']],
                ['IL-008', 'Farhan', 'Siddiqui', 'male', 'Maintenance Technician', 'Production', 'Maintenance', 'FSD', 'onsite', 'full_time', 'IL-004', '2018-05-21', ['salary', 85000, 'monthly'], [
                    'login' => true, 'group' => 'Mill monthly', 'items' => [['allowance', 'Night shift allowance', 'percent', 10, true]],
                ]],
                ['IL-009', 'Nazia', 'Parveen', 'female', 'Quality Inspector', 'Quality', null, 'FSD', 'onsite', 'full_time', 'IL-004', '2021-07-05', ['salary', 78000, 'monthly'], [
                    'login' => true, 'group' => 'Mill monthly', 'status' => ['on_leave', '-30 days', 'Maternity leave'],
                ]],
                ['IL-011', 'Hira', 'Baig', 'female', 'Export Sales Manager', 'Sales & Export', null, 'KHI', 'hybrid', 'full_time', 'IL-001', '2017-10-02', ['salary', 390000, 'monthly'], ['login' => ['manager']]],
                ['IL-010', 'Usman', 'Ghani', 'male', 'Export Coordinator', 'Sales & Export', null, 'KHI', 'onsite', 'full_time', 'IL-001', '2018-02-19', ['salary', 140000, 'monthly'], [
                    'login' => true, 'changes' => [['manager', '2019-11-01', 'IL-011', 'Export team formed']],
                ]],
                ['IL-012', 'Bilal', 'Ahmed', 'male', 'HR Officer', 'People', null, 'LHR', 'onsite', 'full_time', 'IL-002', '2022-03-01', ['salary', 120000, 'monthly'], [
                    'login' => true, 'changes' => [['job', '+33 days', ['title' => 'Senior HR Officer'], 'Promotion agreed in the November review']],
                ]],
                ['IL-013', 'Zainab', 'Malik', 'female', 'Accounts Officer', 'Finance', null, 'LHR', 'onsite', 'full_time', 'IL-003', '-50 days', ['salary', 110000, 'monthly'], ['login' => true]],
                ['IL-014', 'Imran', 'Sheikh', 'male', 'Loom Operator', 'Production', 'Weaving', 'FSD', 'onsite', 'full_time', 'IL-005', '2017-02-06', ['salary', 59000, 'monthly'], [
                    'group' => 'Mill monthly', 'status' => ['ended', '-75 days', 'Resigned: joining the family business'],
                ]],
                ['IL-015', 'Ahmed', 'Raza', 'male', 'Trainee Merchandiser', 'Sales & Export', null, 'KHI', 'onsite', 'intern', 'IL-011', '-5 days', ['salary', 45000, 'monthly'], [
                    'onboarding' => true, 'missing' => ['bank'],
                ]],
            ],
            'scopes' => [['IL-005', 'shift_supervisor', 'team', 'Weaving', false]],
            'shifts' => [
                'Office' => ['09:00', '17:30', 60, 15, 10, '#315ee8', true],
                'Morning' => ['06:00', '14:00', 30, 10, 5, '#16845b', false],
                'Evening' => ['14:00', '22:00', 30, 10, 5, '#b06a00', false],
                'Night' => ['22:00', '06:00', 30, 15, 5, '#5b3cc4', false],
            ],
            'rotations' => [
                'Mill three-shift weekly' => [['Morning', 6], [null, 1], ['Evening', 6], [null, 1], ['Night', 6], [null, 1]],
            ],
            'assignments' => [
                ['IL-005', 'rotation', 'Mill three-shift weekly', '-63 days', null],
                ['IL-006', 'rotation', 'Mill three-shift weekly', '-63 days', null],
                ['IL-007', 'rotation', 'Mill three-shift weekly', '-56 days', null],
                ['IL-008', 'shift', 'Night', '-90 days', null],
                ['IL-009', 'shift', 'Morning', '-200 days', null],
            ],
            'approval_chains' => ['shift' => ['manager'], 'hours' => ['manager', 'role:hr_admin']],
            'shift_requests' => [
                ['IL-006', 'Morning', 8, 3, 'pending', 'My father has a hospital appointment in the evenings that week.'],
                ['IL-008', 'Evening', 4, 2, 'approved', 'Covering the evening maintenance slot while Shahid is on leave.'],
            ],
            'hours_requests' => [
                ['IL-012', 6, 14, 'step1', 'Studying for my MBA in the evenings next semester.'],
            ],
            'leave' => [
                'types' => [
                    ['Casual leave', 'CL', '#b06a00', true, true, 'manager', false, null],
                    ['Hajj leave', 'HJ', '#0e7490', true, false, 'manager_then_hr', true, null],
                ],
                'policies' => [
                    ['AL', 'Annual leave', 14, 'upfront', 7],
                    ['SL', 'Sick leave', 10, 'upfront', 0],
                    ['CL', 'Casual leave', 10, 'upfront', 0],
                    ['PL', 'Maternity leave', 72, 'upfront', 0],
                ],
                'adjustments' => [
                    ['IL-006', 'AL', 3, 'carry_over', 'Carried over from 2025'],
                    ['IL-005', 'AL', 1, 'adjustment', 'Worked on Iqbal Day (9 November) to finish an export order'],
                ],
                'requests' => [
                    ['IL-009', 'PL', -30, 60, 'approved', 'Maternity leave; expected due date early this month.'],
                    ['IL-006', 'AL', -120, 3, 'approved', 'Family wedding in Jhang.'],
                    ['IL-006', 'CL', -12, 1, 'approved', 'Son unwell, taking him to the doctor.'],
                    ['IL-006', 'AL', 10, 2, 'pending', 'Visiting my parents in Toba Tek Singh.'],
                    ['IL-007', 'SL', -20, 2, 'approved', 'Fever; medical certificate handed to HR.'],
                    ['IL-008', 'CL', 3, 1, 'declined', 'Personal errand.', ['comment' => 'Night maintenance is short that day; can you take the Monday after instead?']],
                    ['IL-012', 'AL', 20, 5, 'info', 'Umrah with my family.'],
                    ['IL-013', 'CL', 6, 1, 'pending', 'Bank appointment for my car loan.', ['half' => 'single']],
                    ['IL-011', 'AL', -200, 5, 'approved', 'Holiday in Hunza.'],
                    ['IL-010', 'SL', -8, 1, 'approved', 'Dentist appointment.', ['half' => 'single']],
                    ['IL-005', 'UL', 15, 2, 'step1', 'Moving house to Madina Town.'],
                    ['IL-004', 'HJ', 160, 15, 'pending', 'Performing Hajj in 2027.'],
                    ['IL-003', 'AL', -40, 3, 'cancelled', 'Trip to Murree.'],
                    ['IL-002', 'AL', 25, 4, 'approved', 'Year-end family holiday.'],
                    ['IL-014', 'AL', -150, 2, 'approved', 'Personal work in the village.'],
                    ['IL-001', 'AL', -95, 4, 'approved', 'Business and family trip to Dubai.'],
                ],
            ],
            'attendance' => ['corrections' => [
                ['IL-012', 'missed_clock_out', 1, '09:00', '17:40', 'pending', 'Forgot to clock out before leaving for the bank.'],
                ['IL-013', 'fix_times', 4, '09:05', '17:35', 'approved', 'The terminal marked me late; I was in the induction session from 9.'],
                ['IL-010', 'missed_shift', 6, '09:00', '17:30', 'declined', 'Worked from the port office all day for a customs inspection.'],
                ['IL-011', 'fix_times', 8, '08:45', '19:10', 'info', 'Stayed late for the buyer video call with Hamburg.'],
            ]],
            'contractor_fields' => [
                ['ntn', 'Supplier NTN', 'text', null, true],
                ['category', 'Category', 'select', ['Freight', 'Design', 'Security', 'Maintenance'], false],
            ],
            'contractors' => [
                [
                    'kind' => 'supplier', 'name' => 'Chenab Logistics', 'legal_name' => 'Chenab Logistics (Pvt) Ltd', 'email' => 'accounts@chenablogistics.example',
                    'phone' => '+92 21 3561 0044', 'country' => 'PK', 'address' => 'West Wharf Road, Karachi', 'owner' => 'IL-011', 'currency' => 'PKR',
                    'custom' => ['ntn' => '3328901-2', 'category' => 'Freight'], 'notes' => 'Handles all sea freight to Europe.',
                    'contacts' => [['Adnan Shah', 'Account manager', 'adnan@chenablogistics.example', '+92 300 2214455', true], ['Rehana Khan', 'Billing', 'billing@chenablogistics.example', null, false]],
                    'contracts' => [['Export freight forwarding 2026', '2026-01-01', '2026-12-31', '2026-12-01', 30, 'monthly', 350000, 'PKR', 'active', 'Includes customs clearance at Karachi port.']],
                    'invoices' => [
                        [0, 'CL-2026-0912', '-80 days', '-50 days', 350000, 'paid', 'Freight forwarding, September 2026', ['paid' => ['-48 days', 'HBL-TRF-778201', 'bank_transfer']]],
                        [0, 'CL-2026-1015', '-45 days', '-15 days', 365500, 'approved', 'Freight forwarding, October 2026 (incl. demurrage PKR 15,500)'],
                        [0, 'CL-2026-1118', '-10 days', '+20 days', 350000, 'pending_review', 'Freight forwarding, November 2026'],
                    ],
                ],
                [
                    'kind' => 'person', 'name' => 'Mariam Qadir', 'email' => 'mariam.qadir@studio.example', 'phone' => '+92 321 4455120', 'country' => 'PK',
                    'address' => 'DHA Phase 5, Lahore', 'owner' => 'IL-011', 'currency' => 'PKR', 'custom' => ['ntn' => '7712093-4', 'category' => 'Design'],
                    'contracts' => [['Seasonal print design', '-150 days', '+60 days', '+30 days', 14, 'daily', 18000, 'PKR', 'active', 'Up to 8 days a month.']],
                    'invoices' => [
                        [0, 'MQ-031', '-20 days', '-5 days', 144000, 'received', 'Spring 2027 prints, 8 days'],
                        [0, 'MQ-029', '-50 days', '-35 days', 162000, 'rejected', 'Autumn prints, 9 days', ['reason' => 'Nine days billed but the timesheet shows eight; please resend.']],
                        [0, 'MQ-027', '-82 days', '-67 days', 126000, 'paid', 'Summer prints, 7 days', ['paid' => ['-64 days', 'MCB-00731', 'bank_transfer']]],
                    ],
                ],
                [
                    'kind' => 'supplier', 'name' => 'Faisal Security Services', 'email' => 'ops@faisalsecurity.example', 'country' => 'PK', 'status' => 'inactive',
                    'currency' => 'PKR', 'custom' => ['ntn' => '1192837-1', 'category' => 'Security'], 'notes' => 'Replaced by in-house guards in June.',
                    'contracts' => [['Mill gate security', '2024-07-01', '2026-06-30', null, 30, 'monthly', 210000, 'PKR', 'ended', null]],
                    'invoices' => [[0, 'FSS-0611', '2026-06-01', '2026-06-15', 210000, 'paid', 'Gate security, June 2026', ['paid' => ['2026-06-12', 'HBL-TRF-650113', 'cheque']]]],
                ],
            ],
            'update_requests' => [
                ['IL-006', ['phone' => '+92 301 7788123'], 'New mobile number.', 'pending', null],
                ['IL-005', ['address_line1' => '45 Madina Town', 'postal_code' => '38000'], 'Moved house.', 'approved', 'Updated, thank you.'],
            ],
            'invitations' => [['ahmed.raza@indusloom.example', 'employee', 'IL-015', 'pending']],
            'subscription' => ['plan' => 'Growth', 'status' => 'active', 'starts' => '2025-02-01', 'price' => 5],
        ];
    }
}
