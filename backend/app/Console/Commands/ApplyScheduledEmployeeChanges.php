<?php

namespace App\Console\Commands;

use App\Employees\EmployeeRecord;
use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeJobHistory;
use App\Models\EmployeeLocationHistory;
use App\Models\EmployeeManagerHistory;
use App\Models\EmployeeStatusHistory;
use App\Tenancy\CurrentCompany;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * Switches on future-dated employee changes (job and working hours, manager, location, status)
 * once their date arrives, company by company. Scheduled daily (routes/console.php); safe to repeat.
 */
#[Signature('employees:apply-scheduled-changes')]
#[Description('Bring employees\' current job, hours, manager, location and status in line with changes that start today')]
class ApplyScheduledEmployeeChanges extends Command
{
    public function handle(CurrentCompany $currentCompany): int
    {
        $updated = 0;

        Company::query()->orderBy('id')->each(function (Company $company) use ($currentCompany, &$updated): void {
            $updated += $currentCompany->runAs($company, fn (): int => $this->applyForCompany());
        });

        $this->info("Employees updated: {$updated}.");

        return self::SUCCESS;
    }

    private function applyForCompany(): int
    {
        $today = now()->toDateString();
        $updated = 0;

        /** @var array<class-string<Model>, callable(Model): array<string, mixed>> $types */
        $types = [
            EmployeeJobHistory::class => fn (EmployeeJobHistory $row): array => [
                'current_job_title' => $row->job_title, 'current_department_id' => $row->department_id, 'current_team_id' => $row->team_id,
                'current_employment_type' => $row->employment_type, 'current_working_hours_per_day' => $row->working_hours_per_day,
            ],
            EmployeeManagerHistory::class => fn (EmployeeManagerHistory $row): array => ['current_manager_id' => $row->manager_employee_id],
            EmployeeLocationHistory::class => fn (EmployeeLocationHistory $row): array => ['current_location_id' => $row->location_id, 'current_work_arrangement' => $row->work_arrangement],
            EmployeeStatusHistory::class => fn (EmployeeStatusHistory $row): array => [
                'current_status' => $row->status,
                ...($row->status === Employee::STATUS_ENDED ? ['end_date' => $row->valid_from->toDateString()] : []),
            ],
        ];

        foreach ($types as $class => $columns) {
            // Only rows that started recently need checking; older ones were applied when made or on earlier runs.
            $rows = $class::query()->with('employee')->where('valid_from', '<=', $today)->where('valid_from', '>=', now()->subDays(31)->toDateString())
                ->where(fn ($query) => $query->whereNull('valid_to')->orWhere('valid_to', '>', $today))->get();

            foreach ($rows as $row) {
                $employee = $row->employee;
                if ($employee === null) {
                    continue;
                }

                $values = $columns($row);
                $differs = collect($values)->contains(fn ($value, string $column): bool => (string) $employee->getAttribute($column) !== (string) $value
                    && ! (is_numeric($value) && is_numeric($employee->getAttribute($column)) && (float) $value === (float) $employee->getAttribute($column)));

                if ($differs) {
                    EmployeeRecord::applyCurrent($employee, $values);
                    $updated++;
                }
            }
        }

        return $updated;
    }
}
