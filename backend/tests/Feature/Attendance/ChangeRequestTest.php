<?php

namespace Tests\Feature\Attendance;

use App\Employees\EmployeeRecord;
use App\Models\ApprovalRequest;
use App\Models\AttendanceRecord;
use App\Models\CompanyUser;
use App\Models\Employee;
use App\Models\Role;
use App\Models\ShiftAssignment;
use App\Models\ShiftChangeRequest;
use App\Models\User;
use App\Models\WorkingHoursChangeRequest;
use App\Models\WorkShift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithCompany;
use Tests\Concerns\SetsUpAttendance;
use Tests\TestCase;

/**
 * Shift-change and working-hours-change requests, through the approval chain the company chose.
 */
class ChangeRequestTest extends TestCase
{
    use InteractsWithCompany, RefreshDatabase, SetsUpAttendance;

    private WorkShift $morning;

    private WorkShift $night;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-06 08:00:00');
        $this->setUpCompany();
        $this->setUpAttendance();
        $this->asCompany(function (): void {
            $this->worker->forceFill(['start_date' => '2020-01-01'])->save();
            app(EmployeeRecord::class)->changeJob($this->worker, ['job_title' => 'Designer', 'working_hours_per_day' => 8], '2020-01-01', 'Joined');
            $this->morning = $this->makeShift('Morning', '06:00', '14:00', 0, true);
            $this->night = $this->makeShift('Night', '22:00', '06:00');
        });
    }

    private function askForNight(array $extra = []): TestResponse
    {
        return $this->inCompany($this->workerUser)->postJson('/api/shift-changes', [
            'work_shift_id' => $this->night->id, 'start_date' => '2026-07-08', 'end_date' => '2026-07-09', 'reason' => 'Childcare', ...$extra,
        ]);
    }

    private function approval(string $type): ApprovalRequest
    {
        return $this->asCompany(fn () => ApprovalRequest::query()->with('steps')->where('type', $type)->latest()->firstOrFail());
    }

    private function approve(User $user, string $approvalId): void
    {
        $this->inCompany($user)->postJson("/api/approvals/{$approvalId}/decide", ['decision' => 'approve'])->assertOk();
    }

    private function chain(array $steps, string $field = 'shift_change_approval'): TestResponse
    {
        return $this->inCompany()->putJson('/api/attendance/settings', [$field => $steps]);
    }

    /**
     * @return Collection<string, array<string, mixed>>
     */
    private function july()
    {
        return collect($this->inCompany($this->workerUser)->getJson('/api/me/attendance?month=2026-07')->json('days'))->keyBy('date');
    }

    public function test_by_default_the_manager_approves_and_the_shift_changes_for_those_days(): void
    {
        $this->askForNight()->assertCreated()->assertJsonPath('status', 'pending');
        $approval = $this->approval('shift_change');
        $this->assertSame($this->workerManager->id, $approval->steps->first()->approver_user_id);

        $this->approve($this->workerManager, $approval->id);

        $days = collect($this->inCompany($this->workerUser)->getJson('/api/me/shifts?from=2026-07-07&to=2026-07-10')->json('days'))->pluck('shift.name', 'date')->all();
        $this->assertSame(['2026-07-07' => 'Morning', '2026-07-08' => 'Night', '2026-07-09' => 'Night', '2026-07-10' => 'Morning'], $days);
        $this->inCompany($this->workerUser)->getJson('/api/me/shift-changes')->assertJsonPath('data.0.status', 'approved')->assertJsonPath('data.0.can_withdraw', true);
    }

    public function test_the_company_chooses_a_chain_of_manager_then_a_named_person(): void
    {
        $ops = $this->memberWithRole(Role::HR_ADMIN);
        $this->chain(['manager', "user:{$ops->id}"])->assertOk()->assertJsonPath('shift_change_approval', ['manager', "user:{$ops->id}"]);

        $this->askForNight()->assertCreated();
        $approval = $this->approval('shift_change');

        $this->approve($this->workerManager, $approval->id);
        $this->assertSame(0, $this->asCompany(fn () => ShiftAssignment::query()->count()));

        $this->approve($ops, $approval->id);
        $this->assertSame(1, $this->asCompany(fn () => ShiftAssignment::query()->where('source', 'request')->count()));
    }

    public function test_the_managers_manager_can_be_a_step(): void
    {
        $director = $this->memberWithRole(Role::MANAGER);
        $this->asCompany(function () use ($director): void {
            $top = Employee::factory()->create(['user_id' => $director->id]);
            $this->worker->manager->forceFill(['current_manager_id' => $top->id])->save();
        });
        $this->chain(['second_manager'])->assertOk()->assertJsonPath('shift_change_approval_text', 'Manager’s manager');

        $this->askForNight()->assertCreated();
        $this->assertSame($director->id, $this->approval('shift_change')->steps->first()->approver_user_id);
    }

    public function test_with_no_approval_the_change_applies_straight_away(): void
    {
        $this->chain([])->assertOk()->assertJsonPath('shift_change_approval_text', 'No approval needed');

        $this->askForNight()->assertCreated()->assertJsonPath('status', 'approved');
        $this->assertSame(0, $this->asCompany(fn () => ApprovalRequest::query()->count()));
    }

    public function test_bad_chains_are_refused(): void
    {
        $this->chain(['role:nobody'])->assertJsonValidationErrors('shift_change_approval.0');
        $this->chain(['manager', 'manager'])->assertJsonValidationErrors('shift_change_approval');
        $this->chain(['user:01ARZ3NDEKTSV4RRFFQ69G5FAV'])->assertJsonValidationErrors('shift_change_approval.0');
        $this->chain(['manager', 'second_manager', 'role:hr_admin', 'role:owner', 'role:manager', 'role:employee'])->assertJsonValidationErrors('shift_change_approval');
    }

    public function test_a_role_nobody_holds_falls_back_to_hr_and_the_settings_warn(): void
    {
        $this->asCompany(fn () => Role::query()->create(['key' => 'ops_lead', 'name' => 'Operations lead']));
        $this->chain(['role:ops_lead'])->assertOk()
            ->assertJsonPath('shift_change_approval_warnings.0', 'Step 1: nobody holds the role Operations lead, so HR administrators take this step.');

        $this->askForNight()->assertCreated();
        $this->assertSame('hr_admin', $this->approval('shift_change')->steps->first()->approver_role);
    }

    public function test_a_named_person_who_lost_access_is_skipped(): void
    {
        $ops = $this->memberWithRole(Role::HR_ADMIN);
        $this->chain(["user:{$ops->id}", 'manager'])->assertOk();
        $this->asCompany(fn () => CompanyUser::query()->where('user_id', $ops->id)->update(['status' => CompanyUser::STATUS_SUSPENDED]));

        $this->inCompany()->getJson('/api/attendance/settings')->assertJsonPath('shift_change_approval_warnings.0', 'Step 1: this person no longer has access, so the step is skipped.');
        $this->askForNight()->assertCreated();
        $steps = $this->approval('shift_change')->steps;
        $this->assertCount(1, $steps);
        $this->assertSame($this->workerManager->id, $steps->first()->approver_user_id);
    }

    public function test_the_same_approver_twice_in_a_row_decides_once(): void
    {
        $this->chain(['manager', "user:{$this->workerManager->id}"])->assertOk();

        $this->askForNight()->assertCreated();
        $this->assertCount(1, $this->approval('shift_change')->steps);
    }

    public function test_requests_must_be_for_another_shift_in_the_future_and_not_overlap(): void
    {
        $this->askForNight(['start_date' => '2026-07-01', 'end_date' => '2026-07-02'])->assertJsonValidationErrors(['start_date' => 'Shift changes are for today or later.']);
        $this->askForNight(['work_shift_id' => $this->morning->id])->assertJsonValidationErrors('work_shift_id');
        $this->askForNight(['end_date' => '2026-08-20'])->assertJsonValidationErrors('end_date');

        $this->askForNight()->assertCreated();
        $this->askForNight(['start_date' => '2026-07-09', 'end_date' => '2026-07-10'])
            ->assertJsonValidationErrors(['start_date' => 'A shift change for some of these days is already waiting for a decision.']);
    }

    public function test_today_cannot_change_once_clocked_in(): void
    {
        $this->asCompany(fn () => AttendanceRecord::query()->create(['employee_id' => $this->worker->id, 'work_date' => '2026-07-06', 'clock_in_at' => '2026-07-06 07:00:00']));

        $this->askForNight(['start_date' => '2026-07-06', 'end_date' => '2026-07-06'])
            ->assertJsonValidationErrors(['start_date' => "{$this->worker->fullName()} has already clocked in today. Start the change tomorrow."]);
    }

    public function test_a_manager_asks_for_their_report_and_the_manager_step_is_skipped(): void
    {
        $this->inCompany($this->workerManager)->postJson('/api/shift-changes', [
            'employee_id' => $this->worker->id, 'work_shift_id' => $this->night->id, 'start_date' => '2026-07-08', 'end_date' => '2026-07-08', 'reason' => 'Cover',
        ])->assertCreated();

        // The only step was the manager, who asked; the request falls back to HR.
        $this->assertSame('hr_admin', $this->approval('shift_change')->steps->first()->approver_role);
    }

    public function test_an_employee_cannot_ask_for_someone_else(): void
    {
        $other = $this->asCompany(fn () => Employee::factory()->create());

        $this->askForNight(['employee_id' => $other->id])->assertJsonValidationErrors(['employee_id' => 'You can only ask for yourself or for people you manage.']);
    }

    public function test_the_requester_can_cancel_an_open_request(): void
    {
        $id = $this->askForNight()->json('id');

        $this->inCompany($this->workerUser)->postJson("/api/shift-changes/{$id}/cancel")->assertOk();
        $this->inCompany($this->workerUser)->getJson('/api/me/shift-changes')->assertJsonPath('data.0.status', 'cancelled');
        $this->inCompany($this->workerUser)->postJson("/api/shift-changes/{$id}/cancel")->assertJsonValidationErrors('status');
    }

    public function test_an_approved_change_can_be_withdrawn_for_days_not_started(): void
    {
        $this->chain([])->assertOk();
        $id = $this->askForNight()->json('id');

        $this->inCompany($this->workerUser)->postJson("/api/shift-changes/{$id}/withdraw")->assertOk();
        $this->inCompany($this->workerUser)->getJson('/api/me/shift-changes')->assertJsonPath('data.0.status', 'withdrawn');
        $this->assertSame('Morning', $this->inCompany($this->workerUser)->getJson('/api/me/shifts?from=2026-07-08&to=2026-07-08')->json('days.0.shift.name'));
    }

    public function test_a_waiting_manager_step_moves_to_the_new_manager(): void
    {
        $this->askForNight()->assertCreated();
        $newManagerUser = $this->memberWithRole(Role::MANAGER);

        $this->asCompany(function () use ($newManagerUser): void {
            $newManager = Employee::factory()->create(['user_id' => $newManagerUser->id, 'current_manager_id' => $this->worker->current_manager_id]);
            app(EmployeeRecord::class)->changeManager($this->worker, $newManager->id, '2026-07-06', 'Team change');
        });

        $this->assertSame($newManagerUser->id, $this->approval('shift_change')->steps->first()->approver_user_id);
    }

    public function test_open_requests_are_cancelled_when_the_person_leaves(): void
    {
        $this->askForNight()->assertCreated();

        $this->asCompany(fn () => app(EmployeeRecord::class)->changeStatus($this->worker, Employee::STATUS_ENDED, '2026-07-06', 'Resigned'));

        $this->assertSame(ShiftChangeRequest::STATUS_CANCELLED, $this->asCompany(fn () => ShiftChangeRequest::query()->first()->status));
    }

    public function test_approved_working_hours_become_the_new_daily_hours_from_their_date(): void
    {
        $this->inCompany($this->workerUser)->postJson('/api/working-hours-changes', ['working_hours_per_day' => 6, 'effective_from' => '2026-07-07', 'reason' => 'Study'])
            ->assertCreated()->assertJsonPath('status', 'pending');

        // Default chain: manager, then HR.
        $approval = $this->approval('working_hours_change');
        $this->assertCount(2, $approval->steps);
        $this->approve($this->workerManager, $approval->id);
        $this->approve($this->memberWithRole(Role::HR_ADMIN), $approval->id);

        $this->travelTo('2026-07-08 08:00:00');
        $this->artisan('employees:apply-scheduled-changes')->assertSuccessful();
        $this->assertSame(6.0, $this->asCompany(fn () => $this->worker->fresh()->workingHoursPerDay()));
        $days = $this->july();
        $this->assertSame(480, $days['2026-07-06']['expected_minutes']); // before the change
        $this->assertSame(360, $days['2026-07-08']['expected_minutes']);
    }

    public function test_hours_approved_after_their_date_apply_from_the_day_of_approval(): void
    {
        $this->chain(['manager'], 'working_hours_change_approval')->assertOk();
        $this->inCompany($this->workerUser)->postJson('/api/working-hours-changes', ['working_hours_per_day' => 6, 'effective_from' => '2026-07-07', 'reason' => 'Study'])->assertCreated();

        $this->travelTo('2026-07-09 08:00:00');
        $this->approve($this->workerManager, $this->approval('working_hours_change')->id);

        $this->inCompany($this->workerUser)->getJson('/api/me/working-hours-changes')->assertJsonPath('data.0.applied_from', '2026-07-09');
        $days = $this->july();
        $this->assertSame(480, $days['2026-07-08']['expected_minutes']);
        $this->assertSame(360, $days['2026-07-09']['expected_minutes']);
    }

    public function test_future_hours_switch_on_when_their_date_arrives(): void
    {
        $this->chain([], 'working_hours_change_approval')->assertOk();
        $this->inCompany($this->workerUser)->postJson('/api/working-hours-changes', ['working_hours_per_day' => 6, 'effective_from' => '2026-07-10', 'reason' => 'Study'])
            ->assertJsonPath('status', 'approved');
        $this->assertSame(8.0, $this->asCompany(fn () => $this->worker->fresh()->workingHoursPerDay()));

        $this->travelTo('2026-07-10 01:00:00');
        $this->artisan('employees:apply-scheduled-changes')->assertSuccessful();

        $this->assertSame(6.0, $this->asCompany(fn () => $this->worker->fresh()->workingHoursPerDay()));
    }

    public function test_working_hours_must_change_and_only_one_request_at_a_time(): void
    {
        $this->inCompany($this->workerUser)->postJson('/api/working-hours-changes', ['working_hours_per_day' => 8, 'effective_from' => '2026-07-06', 'reason' => 'Same'])
            ->assertJsonValidationErrors('working_hours_per_day');

        $this->chain(['role:hr_admin'], 'working_hours_change_approval')->assertOk();
        $this->inCompany($this->workerUser)->postJson('/api/working-hours-changes', ['working_hours_per_day' => 7, 'effective_from' => '2026-07-10', 'reason' => 'Study'])->assertCreated();
        $this->inCompany($this->workerUser)->postJson('/api/working-hours-changes', ['working_hours_per_day' => 6, 'effective_from' => '2026-07-10', 'reason' => 'Study'])
            ->assertJsonValidationErrors(['working_hours_per_day' => 'A working hours change is already waiting for a decision.']);

        $this->assertSame(WorkingHoursChangeRequest::STATUS_PENDING, $this->asCompany(fn () => WorkingHoursChangeRequest::query()->first()->status));
    }

    public function test_shift_changes_show_in_the_approvals_inbox(): void
    {
        $this->askForNight()->assertCreated();

        $this->inCompany($this->workerManager)->getJson('/api/approvals?view=waiting')
            ->assertJsonPath('data.0.type', 'shift_change')
            ->assertJsonPath('data.0.approver_inactive', false)
            ->assertJsonPath('types.0.label', 'Shift change');
    }
}
