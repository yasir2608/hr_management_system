<?php

/*
|--------------------------------------------------------------------------
| Data retention for former employees
|--------------------------------------------------------------------------
|
| Decided by the owner on 11 December 2026 (docs/Release1_Readiness.md).
|
| - HR data (documents, leave, attendance, shifts, onboarding, requests and
|   personal contact details) is removed this many years after the
|   employee's end date.
| - Payroll data (payslips, the employee's lines in payroll runs, pay, tax
|   details and bank accounts, payroll-only documents) is kept until this
|   many years after the end of the last tax year the employee was paid in,
|   per payroll country. Then the employee record is anonymised.
|
| The payroll figures are working values until payroll specialists confirm
| them: UK 3 years (HMRC), US 4 years (IRS employment tax records),
| Pakistan 6 years. Countries not listed use `payroll_default_years`.
|
| The activity history log is append-only and is never purged.
|
*/

return [
    'hr_years_after_leaving' => 3,

    'payroll_years_after_tax_year' => [
        'GB' => 3,
        'US' => 4,
        'PK' => 6,
    ],

    'payroll_default_years' => 6,
];
