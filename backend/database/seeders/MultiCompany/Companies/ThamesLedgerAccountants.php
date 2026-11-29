<?php

namespace Database\Seeders\MultiCompany\Companies;

use Database\Seeders\MultiCompany\Holidays;

/**
 * Thames Ledger Accountants: a small chartered accountancy practice in London.
 * Europe/London, GBP, Monday to Friday.
 *
 * Covers: sign-in codes required for everyone (MFA, codes go to the mail log), a leave year
 * starting in April with a 2025 and a 2026 policy version, exam leave, attendance switched off
 * (no clock-in pages), one person who is both HR and payroll administrator, an outside auditor
 * with a read-only custom role, monthly payroll on the 25th with a second review, a retiree,
 * a three-level reporting line, and an overdue M.Y HRMS invoice.
 */
final class ThamesLedgerAccountants
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'name' => 'Thames Ledger Accountants',
            'legal_name' => 'Thames Ledger LLP',
            'country' => 'GB',
            'domain' => 'thamesledger.example',
            'contact_email' => 'office@thamesledger.example',
            'phone' => '+44 20 7946 0815',
            'address' => ['3 Bankside Walk', 'London', 'Greater London', 'SE1 9DT'],
            'require_mfa' => true,
            'settings' => ['timezone' => 'Europe/London', 'currency' => 'GBP', 'work_days' => [1, 2, 3, 4, 5], 'week_start_day' => 1, 'date_format' => 'd/m/Y'],
            'preferences' => [
                'leave_year_start_month' => 4, 'half_day_leave_allowed' => true, 'insufficient_balance_rule' => 'block',
                'attendance_enabled' => false, 'standard_hours_per_day' => 7.5, 'confirmed_at' => now()->subYears(2),
            ],
            'notifications' => ['reminder_after_days' => 1, 'reminder_repeat_days' => 1, 'max_reminders' => 5],
            'payroll' => [
                'countries' => ['GB'], 'primary' => 'GB',
                'settings' => ['GB' => [
                    'currency' => 'GBP', 'pay_frequency' => 'monthly', 'period_start_day' => 1, 'pay_date_rule' => 'fixed_day', 'pay_day' => 25, 'input_cutoff_days' => 5,
                    'require_second_review' => true,
                    'employer_details' => ['paye_reference' => '583/TL90311', 'accounts_office_reference' => '583PT00903118', 'pension_provider' => 'NEST', 'employment_allowance' => 'yes'],
                ]],
                'groups' => [['name' => 'Monthly payroll', 'country_code' => 'GB']],
                'runs' => ['approved' => 3, 'current' => 'draft'],
            ],
            'locations' => [
                'LON' => ['Bankside office', 'GB', 'London', 'Greater London', 'Europe/London', [51.5079, -0.0977, 100], '3 Bankside Walk', 'SE1 9DT'],
            ],
            'departments' => [
                'Partners' => ['PTN', null],
                'Audit' => ['AUD', null],
                'Tax' => ['TAX', null],
                'Practice office' => ['OFF', null],
            ],
            'holidays' => Holidays::england(),
            'roles' => [
                'auditor' => ['External auditor', 'Read-only access to reports and the activity history for the annual audit.', ['reports.hr.view', 'payroll.reports.view', 'activity.view', 'employees.view']],
            ],
            'members' => [
                ['email' => 'neil@harwoodaudit.example', 'name' => 'Neil Harwood', 'roles' => ['auditor'], 'joined' => '-30 days'],
            ],
            'people' => [
                ['TL-001', 'Eleanor', 'Hayes', 'female', 'Managing Partner', 'Partners', null, 'LON', 'hybrid', 'full_time', null, '2008-10-01', ['salary', 145000, 'annual'], ['login' => ['owner'], 'user' => ['mfa_enabled' => true]]],
                ['TL-002', 'Rupert', 'Lane', 'male', 'Audit Partner', 'Partners', null, 'LON', 'hybrid', 'full_time', 'TL-001', '2012-01-09', ['salary', 128000, 'annual'], ['login' => ['manager']]],
                ['TL-003', 'Margaret', 'Osei', 'female', 'Practice Manager', 'Practice office', null, 'LON', 'onsite', 'full_time', 'TL-001', '2015-04-20', ['salary', 48000, 'annual'], ['login' => ['hr_admin', 'payroll_admin'], 'preferred' => 'Maggie']],
                ['TL-004', 'Hassan', 'Javed', 'male', 'Audit Senior', 'Audit', null, 'LON', 'hybrid', 'full_time', 'TL-002', '2021-09-06', ['salary', 46000, 'annual'], [
                    'login' => true, 'starting_title' => 'Audit Associate', 'starting_pay' => ['salary', 31000, 'annual'],
                    'changes' => [['job', '2025-09-01', ['title' => 'Audit Senior'], 'Promoted after ACA qualification'], ['pay', '2025-09-01', 43000, 'Promotion'], ['pay', '2026-04-01', 46000, 'Annual review']],
                ]],
                ['TL-005', 'Isla', 'Robertson', 'female', 'Audit Associate', 'Audit', null, 'LON', 'hybrid', 'full_time', 'TL-004', '2024-09-02', ['salary', 33000, 'annual'], ['login' => true, 'tax' => ['student_loan_plan' => 'plan_2']]],
                ['TL-006', 'George', 'Whitmore', 'male', 'Tax Manager', 'Tax', null, 'LON', 'hybrid', 'full_time', 'TL-001', '2016-02-01', ['salary', 72000, 'annual'], ['login' => ['manager']]],
                ['TL-007', 'Amelia', 'Sharp', 'female', 'Tax Assistant', 'Tax', null, 'LON', 'hybrid', 'part_time', 'TL-006', '2022-05-16', ['salary', 16500, 'annual', 22.5], ['login' => true, 'hours' => 4.5]],
                ['TL-008', 'Felix', 'Turner', 'male', 'Trainee Accountant', 'Tax', null, 'LON', 'onsite', 'intern', 'TL-006', '-40 days', ['salary', 26000, 'annual'], ['login' => true]],
                ['TL-009', 'Naomi', 'Fraser', 'female', 'Bookkeeper', 'Practice office', null, 'LON', 'onsite', 'part_time', 'TL-003', '2010-03-01', ['salary', 18500, 'annual', 22.5], [
                    'login' => true, 'hours' => 4.5, 'status' => ['ended', '-20 days', 'Retired after 16 years'],
                ]],
            ],
            'leave' => [
                'types' => [['Exam leave', 'EX', '#0e7490', true, true, 'manager', true, null]],
                'policies' => [
                    ['AL', 'Annual leave 2025/26', 23, 'upfront', 5, 'series' => 'annual', 'from' => '2025-04-01', 'to' => '2026-04-01'],
                    ['AL', 'Annual leave', 25, 'upfront', 5, 'series' => 'annual', 'from' => '2026-04-01'],
                    ['SL', 'Sick leave', 10, 'upfront', 0],
                    ['PL', 'Maternity leave', 130, 'upfront', 0],
                    ['EX', 'Study and exam leave', 5, 'upfront', 0, 'applies_to' => ['types' => ['full_time', 'intern']]],
                ],
                'adjustments' => [
                    ['TL-004', 'AL', 4, 'carry_over', 'Carried over from 2025/26 (busy season)'],
                    ['TL-005', 'AL', 1, 'adjustment', 'Extra day for covering the January filing weekend'],
                ],
                'requests' => [
                    ['TL-004', 'AL', -150, 5, 'approved', 'Holiday in Lisbon.'],
                    ['TL-004', 'SL', -3, 1, 'approved', 'Stomach bug.'],
                    ['TL-005', 'EX', 45, 2, 'pending', 'ICAEW Audit and Assurance exam and revision day.'],
                    ['TL-005', 'AL', 14, 3, 'declined', 'Christmas shopping trip to Edinburgh.', ['comment' => 'We have two year-end audits closing that week. Could you take the week after?']],
                    ['TL-008', 'EX', 60, 2, 'approved', 'Certificate level exams.'],
                    ['TL-007', 'AL', 7, 1, 'pending', 'Parents’ evening.', ['half' => 'single']],
                    ['TL-006', 'AL', -30, 3, 'approved', 'Half-term break.'],
                    ['TL-002', 'AL', 35, 5, 'info', 'Family skiing trip.'],
                    ['TL-003', 'AL', 20, 2, 'approved', 'Christmas shopping.'],
                    ['TL-009', 'AL', -100, 2, 'approved', 'Grandchildren visiting.'],
                ],
            ],
            'contractors' => [
                [
                    'kind' => 'supplier', 'name' => 'Bytewise IT Support', 'legal_name' => 'Bytewise Ltd', 'email' => 'billing@bytewise.example', 'country' => 'GB', 'currency' => 'GBP',
                    'owner' => 'TL-003', 'contacts' => [['Sam Okoro', 'Support desk', 'help@bytewise.example', '+44 20 7946 0999', true]],
                    'contracts' => [['Managed IT support', '2024-01-01', null, '2026-12-31', 90, 'monthly', 350, 'GBP', 'active', 'Includes Microsoft 365 licences.']],
                    'invoices' => [
                        [0, 'BW-24771', '-28 days', '+2 days', 350, 'approved', 'Managed IT, November'],
                        [0, 'BW-24512', '-58 days', '-28 days', 350, 'paid', 'Managed IT, October', ['paid' => ['-30 days', 'FPS-1003', 'bank_transfer']]],
                    ],
                ],
            ],
            'update_requests' => [['TL-005', ['phone' => '+44 7700 900765'], 'New phone contract.', 'declined', 'That number has a digit missing; please check and send again.']],
            'subscription' => ['plan' => 'Starter', 'status' => 'active', 'starts' => '2024-04-01', 'overdue' => true],
        ];
    }
}
