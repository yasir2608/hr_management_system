<?php

namespace App\Console\Commands;

use App\Employees\DataRetention;
use App\Models\Company;
use App\Tenancy\CurrentCompany;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Removes former employees' HR and payroll data once the retention periods in config/retention.php have passed,
 * company by company. Scheduled daily (routes/console.php); safe to repeat. Use --dry-run to list what is due
 * without changing anything.
 */
#[Signature('employees:purge-expired-data {--dry-run : List what would be removed without removing it}')]
#[Description('Remove former employees\' HR and payroll data whose retention period has passed')]
class PurgeExpiredEmployeeData extends Command
{
    public function handle(CurrentCompany $currentCompany, DataRetention $retention): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $rows = [];
        $hrPurged = 0;
        $payrollPurged = 0;

        Company::query()->orderBy('id')->each(function (Company $company) use ($currentCompany, $retention, $dryRun, &$rows, &$hrPurged, &$payrollPurged): void {
            $currentCompany->runAs($company, function () use ($company, $retention, $dryRun, &$rows, &$hrPurged, &$payrollPurged): void {
                foreach ($retention->due() as $item) {
                    $employee = $item['employee'];
                    $rows[] = [
                        $company->name, $employee->employee_number, $employee->end_date->toDateString(),
                        $item['hr'] ? 'yes' : 'no (due '.$item['hr_due']->toDateString().')',
                        $item['payroll'] ? 'yes' : 'no (due '.$item['payroll_due']->toDateString().')',
                    ];

                    if ($dryRun) {
                        continue;
                    }

                    if ($item['payroll']) {
                        $hrPurged += $employee->hr_data_purged_at === null ? 1 : 0;
                        $retention->purgePayrollData($employee);
                        $payrollPurged++;
                    } elseif ($item['hr']) {
                        $retention->purgeHrData($employee);
                        $hrPurged++;
                    }
                }
            });
        });

        if ($rows !== []) {
            $this->table(['Company', 'Employee', 'End date', 'HR data', 'Payroll data'], $rows);
        }

        $this->info($dryRun
            ? 'Dry run: '.count($rows).' former employee(s) have data due for removal. Nothing was changed.'
            : "HR data removed for {$hrPurged} former employee(s); payroll data removed and record anonymised for {$payrollPurged}.");

        return self::SUCCESS;
    }
}
