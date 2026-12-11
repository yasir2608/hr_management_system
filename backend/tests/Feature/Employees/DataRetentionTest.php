<?php

namespace Tests\Feature\Employees;

use App\Employees\DataRetention;
use App\Models\AttendanceRecord;
use App\Models\Document;
use App\Models\Employee;
use App\Models\EmployeeBankAccount;
use App\Models\EmployeeCompensation;
use App\Models\EmployeeTaxDetail;
use App\Models\PayrollGroup;
use App\Models\PayrollRunEmployee;
use App\Models\Payslip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithCompany;
use Tests\Concerns\SetsUpPayroll;
use Tests\Fixtures\FlatRateRules;
use Tests\TestCase;

class DataRetentionTest extends TestCase
{
    use InteractsWithCompany, RefreshDatabase, SetsUpPayroll;

    private PayrollGroup $group;

    private Employee $leaver;

    private Employee $stayer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo('2026-03-10 09:00:00');
        config(['payroll_rules.versions' => ['GB' => [['class' => FlatRateRules::class, 'from' => '2025-01-01', 'to' => null]]]]);
        $this->setUpCompany();
        $this->group = $this->payrollGroup();
        $this->leaver = $this->payrollEmployee($this->group, 'Ava Patel', ['phone' => '07700 900123', 'personal_email' => 'ava@example.test', 'emergency_contact_name' => 'Sam Patel']);
        $this->stayer = $this->payrollEmployee($this->group, 'Noah Reed');

        // A March 2026 run, paid 31 March 2026 (UK tax year 2025-26, which ends 5 April 2026).
        $runId = $this->inCompany()->postJson('/api/payroll/runs', ['group_id' => $this->group->id, 'period_start' => '2026-03-01'])->assertCreated()->json('id');
        $this->inCompany()->postJson("/api/payroll/runs/{$runId}/calculate")->assertOk();
        $this->inCompany()->postJson("/api/payroll/runs/{$runId}/submit-review")->assertOk();
        $this->inCompany()->postJson("/api/payroll/runs/{$runId}/approve")->assertOk();

        $this->asCompany(function (): void {
            $this->addDocument($this->leaver, 'Contract', Document::VISIBILITY_HR);
            $this->addDocument($this->leaver, 'P45', Document::VISIBILITY_PAYROLL);
            AttendanceRecord::query()->create(['employee_id' => $this->leaver->id, 'clock_in_at' => '2026-03-09 09:00:00', 'clock_out_at' => '2026-03-09 17:00:00']);
            $this->leaver->update(['current_status' => Employee::STATUS_ENDED, 'end_date' => '2026-03-31']);
        });
    }

    private function addDocument(Employee $employee, string $title, string $visibility): Document
    {
        $path = "companies/{$employee->company_id}/employees/{$employee->id}/".str($title)->slug().'.pdf';
        Storage::disk('local')->put($path, 'file');

        return $employee->documents()->create([
            'category' => 'other', 'title' => $title, 'disk' => 'local', 'path' => $path, 'original_name' => "{$title}.pdf",
            'mime_type' => 'application/pdf', 'size_bytes' => 4, 'visibility' => $visibility,
        ]);
    }

    private function purge(array $options = []): void
    {
        $this->artisan('employees:purge-expired-data', $options)->assertSuccessful();
    }

    /**
     * @return array{documents: list<string>, attendance: int, payslips: int, tax: int, bank: int, pay: int}
     */
    private function leaverData(): array
    {
        return $this->asCompany(fn (): array => [
            'documents' => Document::query()->where('documentable_id', $this->leaver->id)->orderBy('title')->pluck('title')->all(),
            'attendance' => AttendanceRecord::query()->where('employee_id', $this->leaver->id)->count(),
            'payslips' => Payslip::query()->where('employee_id', $this->leaver->id)->count(),
            'tax' => EmployeeTaxDetail::query()->where('employee_id', $this->leaver->id)->count(),
            'bank' => EmployeeBankAccount::query()->where('employee_id', $this->leaver->id)->count(),
            'pay' => EmployeeCompensation::query()->where('employee_id', $this->leaver->id)->count(),
        ]);
    }

    public function test_nothing_is_removed_before_the_hr_retention_period_ends(): void
    {
        $this->travelTo('2029-03-30 03:00:00');
        $this->purge();

        $this->assertSame(['documents' => ['Contract', 'P45'], 'attendance' => 1, 'payslips' => 1, 'tax' => 1, 'bank' => 1, 'pay' => 1], $this->leaverData());
        $this->assertNull($this->leaver->fresh()->hr_data_purged_at);
    }

    public function test_hr_data_is_removed_three_years_after_leaving_and_payroll_data_is_kept(): void
    {
        $hrDocument = $this->asCompany(fn () => Document::query()->where('title', 'Contract')->firstOrFail());

        $this->travelTo('2029-03-31 03:00:00');
        $this->purge();

        $this->assertSame(['documents' => ['P45'], 'attendance' => 0, 'payslips' => 1, 'tax' => 1, 'bank' => 1, 'pay' => 1], $this->leaverData());
        Storage::disk('local')->assertMissing($hrDocument->path);

        $leaver = $this->leaver->fresh();
        $this->assertNotNull($leaver->hr_data_purged_at);
        $this->assertNull($leaver->payroll_data_purged_at);
        $this->assertSame([null, null, null, 'Ava', 'Patel'], [$leaver->phone, $leaver->personal_email, $leaver->emergency_contact_name, $leaver->first_name, $leaver->last_name]);
        $this->assertDatabaseHas('activity_log', ['action' => 'employee.hr_data_purged', 'subject_id' => $this->leaver->id]);
    }

    public function test_payroll_data_is_removed_after_the_uk_period_and_the_record_is_anonymised(): void
    {
        $payrollDocument = $this->asCompany(fn () => Document::query()->where('title', 'P45')->firstOrFail());

        // UK: 3 years after the end of tax year 2025-26, so from 6 April 2029.
        $this->travelTo('2029-04-05 03:00:00');
        $this->purge();
        $this->assertSame(1, $this->leaverData()['payslips'], 'Still inside the UK payroll period.');

        $this->travelTo('2029-04-06 03:00:00');
        $this->purge();

        $this->assertSame(['documents' => [], 'attendance' => 0, 'payslips' => 0, 'tax' => 0, 'bank' => 0, 'pay' => 0], $this->leaverData());
        Storage::disk('local')->assertMissing($payrollDocument->path);

        $leaver = $this->leaver->fresh();
        $this->assertSame([DataRetention::ANONYMISED_FIRST_NAME, DataRetention::ANONYMISED_LAST_NAME, null], [$leaver->first_name, $leaver->last_name, $leaver->date_of_birth]);
        $this->assertNotNull($leaver->payroll_data_purged_at);

        $line = $this->asCompany(fn () => PayrollRunEmployee::query()->where('employee_id', $this->leaver->id)->firstOrFail());
        $this->assertSame(['Former employee', null, []], [$line->employee_name, $line->employee_number, $line->inputs]);
        $this->assertNotEmpty($line->results, 'Amounts stay so the run totals still add up.');
        $this->assertDatabaseHas('activity_log', ['action' => 'employee.payroll_data_purged', 'subject_id' => $this->leaver->id]);
    }

    public function test_current_employees_are_never_touched(): void
    {
        $this->travelTo('2035-01-01 03:00:00');
        $this->purge();

        $stayer = $this->stayer->fresh();
        $this->assertSame(['Noah', null, null], [$stayer->first_name, $stayer->hr_data_purged_at, $stayer->payroll_data_purged_at]);
        $this->assertSame(1, $this->asCompany(fn () => Payslip::query()->where('employee_id', $this->stayer->id)->count()));
        $this->assertSame(1, $this->asCompany(fn () => EmployeeTaxDetail::query()->where('employee_id', $this->stayer->id)->count()));
    }

    public function test_a_dry_run_lists_what_is_due_and_changes_nothing(): void
    {
        $this->travelTo('2029-04-06 03:00:00');
        $this->artisan('employees:purge-expired-data', ['--dry-run' => true])
            ->expectsOutputToContain($this->leaver->employee_number)
            ->expectsOutputToContain('Nothing was changed')
            ->assertSuccessful();

        $this->assertSame(['documents' => ['Contract', 'P45'], 'attendance' => 1, 'payslips' => 1, 'tax' => 1, 'bank' => 1, 'pay' => 1], $this->leaverData());
        $this->assertNull($this->leaver->fresh()->hr_data_purged_at);
    }

    public function test_each_payroll_country_has_its_own_period_from_the_end_of_its_tax_year(): void
    {
        $due = fn (string $country): string => $this->asCompany(function () use ($country): string {
            $employee = Employee::factory()->create(['work_country' => $country, 'current_status' => Employee::STATUS_ENDED, 'end_date' => '2026-03-31']);

            return app(DataRetention::class)->payrollDueDate($employee)->toDateString();
        });

        $this->assertSame('2029-04-06', $due('GB'), 'UK: tax year ends 5 April 2026, plus 3 years.');
        $this->assertSame('2031-01-01', $due('US'), 'US: tax year ends 31 December 2026, plus 4 years.');
        $this->assertSame('2032-07-01', $due('PK'), 'Pakistan: tax year ends 30 June 2026, plus 6 years.');
    }
}
