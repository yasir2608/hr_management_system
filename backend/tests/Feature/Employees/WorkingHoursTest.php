<?php

namespace Tests\Feature\Employees;

use App\Employees\EmployeeRecord;
use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithCompany;
use Tests\Concerns\SetsUpAttendance;
use Tests\TestCase;

/**
 * Each employee has their own daily working hours: 8 unless HR sets another value when adding
 * the employee, and changed later as an effective-dated job change.
 */
class WorkingHoursTest extends TestCase
{
    use InteractsWithCompany, RefreshDatabase, SetsUpAttendance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpCompany();
    }

    /**
     * @return array<string, mixed>
     */
    private function newEmployee(array $overrides = []): array
    {
        return [
            'first_name' => 'Ava', 'last_name' => 'Thompson', 'start_date' => '2025-03-01',
            'job_title' => 'Product designer', 'work_country' => 'GB', ...$overrides,
        ];
    }

    public function test_a_new_employee_works_eight_hours_unless_hr_says_otherwise(): void
    {
        $hr = $this->memberWithRole(Role::HR_ADMIN);

        $this->inCompany($hr)->postJson('/api/employees', $this->newEmployee())
            ->assertCreated()
            ->assertJsonPath('employee.current_working_hours_per_day', 8);

        $this->assertDatabaseHas('employee_job_history', ['job_title' => 'Product designer', 'working_hours_per_day' => 8]);
    }

    public function test_hr_sets_other_hours_when_adding_the_employee(): void
    {
        $hr = $this->memberWithRole(Role::HR_ADMIN);

        $first = $this->inCompany($hr)->postJson('/api/employees', $this->newEmployee(['work_email' => 'b@example.com', 'working_hours_per_day' => 4]))
            ->assertCreated()
            ->assertJsonPath('employee.current_working_hours_per_day', 4)->json('employee.id');
        $this->inCompany($hr)->postJson('/api/employees', $this->newEmployee(['work_email' => 'c@example.com', 'working_hours_per_day' => 9.5, 'manager_id' => $first]))
            ->assertCreated()
            ->assertJsonPath('employee.current_working_hours_per_day', 9.5);
    }

    public function test_hours_must_be_between_1_and_24_in_quarter_hours(): void
    {
        foreach ([0, 25, 7.3, 'eight'] as $hours) {
            $this->inCompany()->postJson('/api/employees', $this->newEmployee(['working_hours_per_day' => $hours]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('working_hours_per_day');
        }
    }

    public function test_hr_changes_the_hours_later_and_the_old_value_stays_in_history(): void
    {
        $ava = $this->asCompany(function (): Employee {
            $employee = Employee::factory()->create(['first_name' => 'Ava', 'work_country' => 'GB', 'start_date' => '2024-01-01']);
            app(EmployeeRecord::class)->changeJob($employee, ['job_title' => 'Designer'], '2024-01-01', 'Joined');

            return $employee;
        });

        $this->inCompany()->postJson("/api/employees/{$ava->id}/changes", [
            'type' => 'job', 'job_title' => 'Designer', 'working_hours_per_day' => 6,
            'effective_from' => '2025-04-01', 'reason' => 'Asked for shorter days',
        ])->assertCreated();

        $profile = $this->inCompany()->getJson("/api/employees/{$ava->id}")->assertOk();
        $profile->assertJsonPath('sections.summary.current_working_hours_per_day', 6);
        $this->assertSame([6.0, 8.0], collect($profile->json('sections.history.job'))->pluck('working_hours_per_day')->map(fn ($hours) => (float) $hours)->all());

        $log = $this->asCompany(fn () => ActivityLog::query()->where('action', 'employee.job_changed')->firstOrFail());
        $this->assertEquals(8, $log->properties['changes']['old']['current_working_hours_per_day']);
        $this->assertEquals(6, $log->properties['changes']['new']['current_working_hours_per_day']);
    }

    public function test_a_job_change_that_leaves_out_the_hours_keeps_them(): void
    {
        $ava = $this->asCompany(function (): Employee {
            $employee = Employee::factory()->create(['work_country' => 'GB', 'start_date' => '2024-01-01']);
            app(EmployeeRecord::class)->changeJob($employee, ['job_title' => 'Designer', 'working_hours_per_day' => 4], '2024-01-01', 'Joined');

            return $employee;
        });

        $this->inCompany()->postJson("/api/employees/{$ava->id}/changes", [
            'type' => 'job', 'job_title' => 'Senior designer', 'effective_from' => '2025-04-01', 'reason' => 'Promotion',
        ])->assertCreated();

        $this->assertEquals(4, $ava->fresh()->current_working_hours_per_day);
    }

    public function test_a_future_change_waits_until_its_date(): void
    {
        $ava = $this->asCompany(function (): Employee {
            $employee = Employee::factory()->create(['work_country' => 'GB', 'start_date' => '2024-01-01']);
            app(EmployeeRecord::class)->changeJob($employee, ['job_title' => 'Designer'], '2024-01-01', 'Joined');

            return $employee;
        });

        $this->inCompany()->postJson("/api/employees/{$ava->id}/changes", [
            'type' => 'job', 'job_title' => 'Designer', 'working_hours_per_day' => 9,
            'effective_from' => now()->addMonth()->toDateString(), 'reason' => 'New shift pattern',
        ])->assertCreated();

        $this->assertEquals(8, $ava->fresh()->current_working_hours_per_day);
    }

    public function test_the_clock_page_uses_the_employees_own_hours(): void
    {
        $this->setUpAttendance();
        $this->asCompany(fn () => $this->worker->forceFill(['current_working_hours_per_day' => 4])->save());

        $this->inCompany($this->workerUser)->getJson('/api/me/clock')
            ->assertOk()
            ->assertJsonPath('standard_hours_per_day', 4);
    }
}
