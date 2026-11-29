<?php

namespace Tests\Feature\Employees;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithCompany;
use Tests\TestCase;

/**
 * Every employee has exactly one manager, except the one person at the top of the company.
 */
class ManagerRuleTest extends TestCase
{
    use InteractsWithCompany, RefreshDatabase;

    private Employee $top;

    private Employee $lead;

    private Employee $report;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpCompany();
        [$this->top, $this->lead, $this->report] = $this->asCompany(function (): array {
            $top = Employee::factory()->create(['first_name' => 'Sarah', 'last_name' => 'Ahmed']);
            $lead = Employee::factory()->create(['current_manager_id' => $top->id]);
            $member = Employee::factory()->create(['current_manager_id' => $lead->id]);

            return [$top, $lead, $member];
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function newEmployee(array $overrides = []): array
    {
        return ['first_name' => 'Taylor', 'last_name' => 'Chen', 'start_date' => '2026-07-06', 'job_title' => 'Designer', 'work_country' => 'GB', ...$overrides];
    }

    private function changeManager(Employee $employee, ?string $managerId): TestResponse
    {
        return $this->inCompany()->postJson("/api/employees/{$employee->id}/changes", ['type' => 'manager', 'manager_id' => $managerId, 'effective_from' => '2026-01-01', 'reason' => 'Reorganisation']);
    }

    public function test_a_new_employee_needs_a_manager_once_the_top_of_the_company_exists(): void
    {
        $this->inCompany()->postJson('/api/employees', $this->newEmployee())
            ->assertJsonValidationErrors(['manager_id' => 'Choose a manager. Only the person at the top of the company can be without one, and that is Sarah Ahmed.']);

        $this->inCompany()->postJson('/api/employees', $this->newEmployee(['manager_id' => $this->lead->id]))->assertCreated();
    }

    public function test_the_first_employee_can_be_the_top_of_the_company(): void
    {
        $this->asCompany(fn () => Employee::query()->forceDelete());

        $this->inCompany()->postJson('/api/employees', $this->newEmployee())->assertCreated();
    }

    public function test_a_manager_cannot_be_removed_while_someone_else_is_the_top(): void
    {
        $this->changeManager($this->report, null)->assertJsonValidationErrors('manager_id');
        $this->changeManager($this->report, $this->top->id)->assertCreated();
    }

    public function test_reporting_lines_cannot_loop(): void
    {
        $this->changeManager($this->lead, $this->report->id)
            ->assertJsonValidationErrors(['manager_id' => "{$this->report->fullName()} already reports to {$this->lead->fullName()}, directly or through others. Reporting lines cannot go round in a loop."]);
    }

    public function test_someone_who_has_left_cannot_be_a_manager(): void
    {
        $this->asCompany(fn () => $this->lead->forceFill(['current_status' => Employee::STATUS_ENDED])->save());

        $this->changeManager($this->report, $this->lead->id)->assertJsonValidationErrors('manager_id');
    }
}
