<?php

namespace App\Employees;

use App\Models\ApprovalRequest;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceDayShift;
use App\Models\AttendanceRecord;
use App\Models\Document;
use App\Models\Employee;
use App\Models\EmployeeBankAccount;
use App\Models\EmployeeCompensation;
use App\Models\EmployeePayItem;
use App\Models\EmployeeTaxDetail;
use App\Models\EmployeeUpdateRequest;
use App\Models\Invitation;
use App\Models\LeaveBalanceAdjustment;
use App\Models\LeaveRequest;
use App\Models\OnboardingTask;
use App\Models\PayrollRun;
use App\Models\PayrollRunEmployee;
use App\Models\Payslip;
use App\Models\ShiftAssignment;
use App\Models\ShiftChangeRequest;
use App\Models\WorkingHoursChangeRequest;
use App\Payroll\TaxYear;
use App\Support\Activity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes former employees' data once its retention period has passed (config/retention.php).
 *
 * Two stages, each done once:
 * - HR data, a set number of years after the end date: documents (except payroll-only ones), leave, attendance,
 *   shifts, onboarding, change requests, invitations and personal contact details. Name, number, date of birth and
 *   address stay, because payroll records still need them.
 * - Payroll data, a set number of years after the end of the last tax year the employee was paid in (per country):
 *   payslips, pay, tax details, bank accounts, payroll-only documents and the identifying parts of their payroll run
 *   lines. The amounts stay so old run totals and reports still add up. Then the employee record is anonymised.
 *
 * Employment history rows (job, manager, location, status) are kept: they hold no contact or identity details and
 * other records rely on them. The activity history log is append-only and is never purged.
 *
 * Must run inside a company context (CurrentCompany::runAs).
 */
final class DataRetention
{
    public const ANONYMISED_FIRST_NAME = 'Former';

    public const ANONYMISED_LAST_NAME = 'employee';

    /**
     * Former employees with data still to remove, and what is due for each.
     *
     * @return list<array{employee: Employee, hr: bool, payroll: bool, hr_due: CarbonImmutable, payroll_due: CarbonImmutable}>
     */
    public function due(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $hrYears = (int) config('retention.hr_years_after_leaving');

        $due = [];

        Employee::withTrashed()
            ->where('current_status', Employee::STATUS_ENDED)
            ->whereNotNull('end_date')
            ->whereNull('payroll_data_purged_at')
            ->where('end_date', '<=', $today->subYears($hrYears)->toDateString())
            ->orderBy('end_date')
            ->each(function (Employee $employee) use ($today, &$due): void {
                $hrDue = $this->hrDueDate($employee);
                $payrollDue = $this->payrollDueDate($employee);
                $hr = $employee->hr_data_purged_at === null && $hrDue->lte($today);
                $payroll = $payrollDue->lte($today);

                if ($hr || $payroll) {
                    $due[] = ['employee' => $employee, 'hr' => $hr, 'payroll' => $payroll, 'hr_due' => $hrDue, 'payroll_due' => $payrollDue];
                }
            });

        return $due;
    }

    public function hrDueDate(Employee $employee): CarbonImmutable
    {
        return CarbonImmutable::parse($employee->end_date)->addYears((int) config('retention.hr_years_after_leaving'));
    }

    /**
     * The latest date any of the employee's payroll countries allows their payroll data to be removed. Each country
     * counts from the end of the tax year holding the employee's end date or their last pay date, whichever is later.
     * An employee never paid is measured by their country of employment.
     */
    public function payrollDueDate(Employee $employee): CarbonImmutable
    {
        $endDate = CarbonImmutable::parse($employee->end_date);

        /** @var array<string, CarbonImmutable> $lastDates country => last relevant date */
        $lastDates = PayrollRun::query()
            ->whereIn('id', PayrollRunEmployee::query()->where('employee_id', $employee->id)->select('payroll_run_id'))
            ->where('status', '!=', 'cancelled')
            ->groupBy('country_code')
            ->selectRaw('country_code, max(pay_date) as last_pay_date')
            ->pluck('last_pay_date', 'country_code')
            ->map(fn (string $payDate): CarbonImmutable => CarbonImmutable::parse($payDate)->max($endDate))
            ->all();

        if ($lastDates === [] || ($employee->work_country !== null && ! isset($lastDates[$employee->work_country]))) {
            $lastDates[$employee->work_country ?? ''] = $endDate;
        }

        $due = $endDate;
        foreach ($lastDates as $country => $lastDate) {
            $years = (int) (config("retention.payroll_years_after_tax_year.{$country}") ?? config('retention.payroll_default_years'));
            $nextTaxYearStart = TaxYear::startFor((string) $country, $lastDate)->addYear();
            $due = $due->max($nextTaxYearStart->addYears($years));
        }

        return $due;
    }

    /**
     * Removes the employee's HR data. Safe to repeat.
     *
     * @return array<string, int> what was removed, by kind
     */
    public function purgeHrData(Employee $employee): array
    {
        if ($employee->hr_data_purged_at !== null) {
            return [];
        }

        $files = [];
        $removed = DB::transaction(function () use ($employee, &$files): array {
            $mine = fn (string $model): Builder => $model::query()->where('employee_id', $employee->id);

            $removed = [
                'documents' => $this->deleteDocuments($employee, payrollOnly: false, files: $files),
                'approval_requests' => $mine(ApprovalRequest::class)->where('type', '!=', 'payroll_run')->delete(),
                'leave_requests' => $mine(LeaveRequest::class)->delete(),
                'leave_adjustments' => $mine(LeaveBalanceAdjustment::class)->delete(),
                'attendance_corrections' => $mine(AttendanceCorrection::class)->delete(),
                'attendance_records' => $mine(AttendanceRecord::class)->delete(),
                'attendance_day_shifts' => $mine(AttendanceDayShift::class)->delete(),
                'shift_assignments' => $mine(ShiftAssignment::class)->delete(),
                'shift_change_requests' => $mine(ShiftChangeRequest::class)->delete(),
                'working_hours_requests' => $mine(WorkingHoursChangeRequest::class)->delete(),
                'onboarding_tasks' => $mine(OnboardingTask::class)->delete(),
                'update_requests' => $mine(EmployeeUpdateRequest::class)->delete(),
                'invitations' => $mine(Invitation::class)->delete(),
            ];

            Employee::withTrashed()->whereKey($employee->id)->update([
                'work_email' => null, 'personal_email' => null, 'phone' => null, 'gender' => null, 'nationality' => null,
                'emergency_contact_name' => null, 'emergency_contact_relationship' => null, 'emergency_contact_phone' => null,
                'hr_data_purged_at' => now(),
            ]);

            return $removed;
        });

        $this->deleteFiles($files);
        Activity::record('employee.hr_data_purged', "HR data of former employee {$employee->employee_number} removed under the retention policy", $employee, ['removed' => array_filter($removed)]);
        $employee->refresh();

        return $removed;
    }

    /**
     * Removes the employee's payroll data and anonymises the record. Removes HR data first if still there. Safe to repeat.
     *
     * @return array<string, int> what was removed, by kind
     */
    public function purgePayrollData(Employee $employee): array
    {
        if ($employee->payroll_data_purged_at !== null) {
            return [];
        }

        $this->purgeHrData($employee);

        $files = [];
        $removed = DB::transaction(function () use ($employee, &$files): array {
            $mine = fn (string $model): Builder => $model::query()->where('employee_id', $employee->id);

            $removed = [
                'documents' => $this->deleteDocuments($employee, payrollOnly: true, files: $files),
                'payslips' => $mine(Payslip::class)->delete(),
                'pay_items' => $mine(EmployeePayItem::class)->delete(),
                'compensation' => $mine(EmployeeCompensation::class)->delete(),
                'tax_details' => $mine(EmployeeTaxDetail::class)->delete(),
                'bank_accounts' => $mine(EmployeeBankAccount::class)->delete(),
                'payroll_lines_anonymised' => 0,
            ];

            // Keep the amounts (run totals and reports must still add up); drop who it was and the input snapshot,
            // which holds tax identifiers and bank details.
            $mine(PayrollRunEmployee::class)->each(function (PayrollRunEmployee $line) use (&$removed): void {
                $line->forceFill(['employee_name' => self::ANONYMISED_FIRST_NAME.' '.self::ANONYMISED_LAST_NAME, 'employee_number' => null, 'inputs' => []])->saveQuietly();
                $removed['payroll_lines_anonymised']++;
            });

            Employee::withTrashed()->whereKey($employee->id)->update([
                'user_id' => null, 'first_name' => self::ANONYMISED_FIRST_NAME, 'last_name' => self::ANONYMISED_LAST_NAME, 'preferred_name' => null,
                'date_of_birth' => null, 'address_line1' => null, 'address_line2' => null, 'city' => null, 'region' => null,
                'postal_code' => null, 'address_country' => null, 'payroll_data_purged_at' => now(),
            ]);

            return $removed;
        });

        $this->deleteFiles($files);
        Activity::record('employee.payroll_data_purged', "Payroll data of former employee {$employee->employee_number} removed and the record anonymised under the retention policy", $employee, ['removed' => array_filter($removed)]);
        $employee->refresh();

        return $removed;
    }

    /**
     * Deletes the employee's document rows: everything except payroll-only documents, or only those. Their files are
     * collected in $files and deleted once the transaction has committed, so a rollback never leaves rows without files.
     *
     * @param  list<array{disk: string, path: string}>  $files
     */
    private function deleteDocuments(Employee $employee, bool $payrollOnly, array &$files): int
    {
        $documents = Document::query()
            ->where('documentable_type', $employee->getMorphClass())
            ->where('documentable_id', $employee->id)
            ->when($payrollOnly, fn (Builder $query) => $query->where('visibility', Document::VISIBILITY_PAYROLL), fn (Builder $query) => $query->where('visibility', '!=', Document::VISIBILITY_PAYROLL))
            ->get();

        foreach ($documents as $document) {
            $files[] = ['disk' => $document->disk, 'path' => $document->path];
            $document->delete();
        }

        return $documents->count();
    }

    /**
     * @param  list<array{disk: string, path: string}>  $files
     */
    private function deleteFiles(array $files): void
    {
        foreach ($files as $file) {
            Storage::disk($file['disk'])->delete($file['path']);
        }
    }
}
