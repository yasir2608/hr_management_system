<?php

namespace Tests\Feature\Attendance;

use App\Access\StarterRoles;
use App\Models\AttendanceRecord;
use App\Models\CompanyPreference;
use App\Models\CompanyUser;
use App\Models\Role;
use App\Models\ShiftAssignment;
use App\Models\ShiftChangeRequest;
use App\Models\WorkShift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithCompany;
use Tests\Concerns\SetsUpAttendance;
use Tests\TestCase;

/**
 * Named shifts, fixed and rotating assignments, and which shift attendance measures a day against.
 */
class ShiftSchedulingTest extends TestCase
{
    use InteractsWithCompany, RefreshDatabase, SetsUpAttendance;

    private WorkShift $morning;

    private WorkShift $night;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-06 08:00:00'); // Monday, 09:00 in London
        $this->setUpCompany();
        $this->setUpAttendance();
        $this->asCompany(function (): void {
            $this->worker->forceFill(['start_date' => '2020-01-01'])->save();
            CompanyPreference::query()->firstOrFail()->forceFill(['attendance_started_on' => '2026-07-01'])->save();
            $this->morning = $this->makeShift('Morning', '06:00', '14:00', 5, true);
            $this->night = $this->makeShift('Night', '22:00', '06:00', 10);
        });
    }

    /**
     * @return array<string, array<string, mixed>|null> date => shift
     */
    private function myShifts(string $from, string $to): array
    {
        return collect($this->inCompany($this->workerUser)->getJson("/api/me/shifts?from={$from}&to={$to}")->assertOk()->json('days'))
            ->mapWithKeys(fn (array $day): array => [$day['date'] => $day['shift']])->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function day(string $date): array
    {
        return collect($this->inCompany($this->workerUser)->getJson('/api/me/attendance?month='.substr($date, 0, 7))->json('days'))->firstWhere('date', $date);
    }

    /**
     * A finished shift, times in UTC (London is UTC+1 in July).
     */
    private function worked(string $date, string $in, string $out, ?string $outDate = null): void
    {
        $this->asCompany(fn () => AttendanceRecord::query()->create([
            'employee_id' => $this->worker->id, 'work_date' => $date, 'clock_in_at' => "{$date} {$in}", 'clock_out_at' => ($outDate ?? $date)." {$out}",
            'clock_in_timezone' => 'Europe/London', 'clock_in_utc_offset' => 60,
        ]));
    }

    private function assign(array $body): TestResponse
    {
        return $this->inCompany()->postJson('/api/attendance/shift-assignments', ['employee_ids' => [$this->worker->id], 'type' => 'fixed', ...$body]);
    }

    public function test_without_an_assignment_everyone_works_the_default_shift(): void
    {
        $days = $this->myShifts('2026-07-06', '2026-07-07');

        $this->assertSame('Morning', $days['2026-07-06']['name']);
        $this->assertSame('default', $days['2026-07-06']['source']);
        $this->assertSame('06:00', $days['2026-07-06']['local_start']);
    }

    public function test_hr_gives_a_fixed_shift_from_a_date(): void
    {
        $this->assign(['work_shift_id' => $this->night->id, 'start_date' => '2026-07-08'])->assertCreated()->assertJsonPath('message', 'Night assigned.');

        $days = $this->myShifts('2026-07-07', '2026-07-09');
        $this->assertSame('Morning', $days['2026-07-07']['name']);
        $this->assertSame('Night', $days['2026-07-08']['name']);
        $this->assertSame('assigned', $days['2026-07-09']['source']);
    }

    public function test_a_rotation_repeats_its_pattern_from_its_start_date(): void
    {
        $rotation = $this->inCompany()->postJson('/api/attendance/rotations', [
            'name' => 'Week on week',
            'pattern' => [['work_shift_id' => $this->morning->id, 'days' => 7], ['work_shift_id' => $this->night->id, 'days' => 7]],
        ])->assertCreated()->assertJsonPath('cycle_days', 14)->json('id');

        $this->assign(['type' => 'rotation', 'shift_rotation_id' => $rotation, 'start_date' => '2026-07-06'])->assertCreated();

        $days = $this->myShifts('2026-07-06', '2026-07-27');
        $this->assertSame('Morning', $days['2026-07-12']['name']);
        $this->assertSame('Night', $days['2026-07-13']['name']);
        $this->assertSame('Night', $days['2026-07-19']['name']);
        $this->assertSame('Morning', $days['2026-07-20']['name']);
        $this->assertSame('rotation', $days['2026-07-20']['source']);
    }

    public function test_rotation_days_off_are_off_and_rotation_shifts_on_weekends_are_working_days(): void
    {
        // From Wednesday 1 July: five days Morning (to Sunday 5th), then two days off (Monday 6th, Tuesday 7th).
        $rotation = $this->inCompany()->postJson('/api/attendance/rotations', [
            'name' => 'Five on two off',
            'pattern' => [['work_shift_id' => $this->morning->id, 'days' => 5], ['work_shift_id' => null, 'days' => 2]],
        ])->assertCreated()->assertJsonPath('pattern.1.off', true)->json('id');
        $this->assign(['type' => 'rotation', 'shift_rotation_id' => $rotation, 'start_date' => '2026-07-01'])->assertCreated();

        // Saturday had a shift and nobody clocked in: a working day, so absent.
        $saturday = $this->day('2026-07-04');
        $this->assertTrue($saturday['is_working_day']);
        $this->assertSame('absent', $saturday['status']);
        $this->assertSame('Morning', $saturday['shift']['name']);

        // Monday is a rotation day off: not a working day, so never "not clocked in" or absent.
        $this->assertTrue($this->myShifts('2026-07-06', '2026-07-06')['2026-07-06']['off']);
        $this->inCompany($this->workerUser)->getJson('/api/me/clock')->assertJsonPath('today.status', 'day_off')->assertJsonPath('today.is_working_day', false);
    }

    public function test_a_rotation_needs_two_parts_a_shift_and_active_shifts(): void
    {
        $this->inCompany()->postJson('/api/attendance/rotations', ['name' => 'One', 'pattern' => [['work_shift_id' => $this->morning->id, 'days' => 7]]])
            ->assertJsonValidationErrors(['pattern' => 'A rotation needs at least two parts. For one shift all the time, assign a fixed shift.']);
        $this->inCompany()->postJson('/api/attendance/rotations', ['name' => 'Off', 'pattern' => [['work_shift_id' => null, 'days' => 2], ['work_shift_id' => null, 'days' => 2]]])
            ->assertJsonValidationErrors(['pattern' => 'A rotation needs at least one shift, not only days off.']);

        $this->asCompany(fn () => $this->night->forceFill(['is_active' => false])->save());
        $this->inCompany()->postJson('/api/attendance/rotations', ['name' => 'Two', 'pattern' => [['work_shift_id' => $this->morning->id, 'days' => 7], ['work_shift_id' => $this->night->id, 'days' => 7]]])
            ->assertJsonValidationErrors('pattern.1.work_shift_id');
    }

    public function test_late_is_measured_against_the_employees_own_shift(): void
    {
        $this->assign(['work_shift_id' => $this->night->id, 'start_date' => '2026-07-01'])->assertCreated();

        // 22:15 – 06:00 London: 15 minutes late against Night (10 minutes of grace).
        $this->worked('2026-07-02', '21:15:00', '05:00:00', '2026-07-03');

        $day = $this->day('2026-07-02');
        $this->assertSame(15, $day['late_by_minutes']);
        $this->assertSame(0, $day['left_early_by_minutes']);
        $this->assertSame('Night', $day['shift']['name']);
    }

    public function test_a_shift_off_daylight_saving_keeps_standard_time_in_summer(): void
    {
        $this->inCompany()->putJson("/api/attendance/shifts/{$this->morning->id}", ['start_time' => '09:00', 'end_time' => '17:00', 'follows_daylight_saving' => false, 'effective_from' => '2026-07-01'])->assertOk();

        // London is UTC+1 in July; on standard time (UTC+0) a 09:00 start is 10:00 on the local clock.
        $this->worked('2026-07-02', '08:30:00', '16:00:00');

        $day = $this->day('2026-07-02');
        $this->assertSame(0, $day['late_by_minutes']); // 09:30 local is before the 10:00 local start
        $this->assertSame(60, $day['left_early_by_minutes']); // 17:00 local, shift ends 18:00 local
        $this->assertSame('10:00', $day['shift']['local_start']);
    }

    public function test_leaving_within_the_early_leave_grace_is_not_left_early(): void
    {
        $this->inCompany()->putJson("/api/attendance/shifts/{$this->morning->id}", ['early_leave_grace_minutes' => 10, 'effective_from' => '2026-07-01'])->assertOk();

        $this->worked('2026-07-02', '05:00:00', '12:55:00'); // left at 13:55, 5 minutes before 14:00
        $this->worked('2026-07-03', '05:00:00', '12:45:00'); // left at 13:45, 15 minutes before

        $this->assertSame(0, $this->day('2026-07-02')['left_early_by_minutes']);
        $this->assertSame(15, $this->day('2026-07-03')['left_early_by_minutes']);
    }

    public function test_changing_shift_times_from_today_keeps_past_days_as_they_were(): void
    {
        $this->worked('2026-07-02', '05:20:00', '13:00:00'); // in at 06:20: 20 minutes late against 06:00
        $this->assertSame(20, $this->day('2026-07-02')['late_by_minutes']);

        $this->inCompany()->putJson("/api/attendance/shifts/{$this->morning->id}", ['start_time' => '07:00'])->assertOk()
            ->assertJsonPath('start_time', '07:00');
        $this->assertSame(20, $this->day('2026-07-02')['late_by_minutes']);

        // Chosen from a past date on purpose, the past days are judged again.
        $this->inCompany()->putJson("/api/attendance/shifts/{$this->morning->id}", ['start_time' => '07:00', 'effective_from' => '2026-07-01'])->assertOk();
        $this->assertSame(0, $this->day('2026-07-02')['late_by_minutes']);
    }

    public function test_a_finished_day_keeps_its_shift_until_hr_replans_it(): void
    {
        $this->worked('2026-07-02', '05:20:00', '13:00:00');
        $this->assertSame('Morning', $this->day('2026-07-02')['shift']['name']);

        // Changed behind the schedule's back: the finished day keeps the shift it was judged with.
        $this->asCompany(fn () => ShiftAssignment::query()->create(['employee_id' => $this->worker->id, 'work_shift_id' => $this->night->id, 'start_date' => '2026-07-01', 'source' => 'manual']));
        $this->assertSame('Morning', $this->day('2026-07-02')['shift']['name']);

        // HR re-plans from a past date through the schedule: those days are judged again.
        $this->assign(['work_shift_id' => $this->night->id, 'start_date' => '2026-07-01', 'replace' => true])->assertCreated();
        $this->assertSame('Night', $this->day('2026-07-02')['shift']['name']);
    }

    public function test_overlapping_assignments_are_shown_and_replaced_around_the_new_one(): void
    {
        $this->assign(['work_shift_id' => $this->night->id, 'start_date' => '2026-07-08'])->assertCreated();

        $body = ['work_shift_id' => $this->morning->id, 'start_date' => '2026-07-10', 'end_date' => '2026-07-12'];
        $this->inCompany()->postJson('/api/attendance/shift-assignments/preview', ['employee_ids' => [$this->worker->id], 'type' => 'fixed', ...$body])
            ->assertOk()->assertJsonPath('employees.0.overlaps.0.shift.name', 'Night');
        $this->assign($body)->assertJsonValidationErrors('employee_ids');

        $this->assign([...$body, 'replace' => true])->assertCreated();

        $days = $this->myShifts('2026-07-09', '2026-07-13');
        $this->assertSame(['Night', 'Morning', 'Morning', 'Morning', 'Night'], array_column(array_values($days), 'name'));
        $this->assertSame(3, $this->asCompany(fn () => ShiftAssignment::query()->count()));
    }

    public function test_a_started_assignment_is_ended_not_deleted(): void
    {
        $started = $this->assign(['work_shift_id' => $this->night->id, 'start_date' => '2026-07-01'])->json('data.0.id');
        $this->inCompany()->deleteJson("/api/attendance/shift-assignments/{$started}")
            ->assertJsonValidationErrors(['assignment' => 'This assignment has already started. End it instead, so past days keep their shift.']);
        $this->inCompany()->patchJson("/api/attendance/shift-assignments/{$started}", ['end_date' => '2026-07-07'])->assertOk()->assertJsonPath('end_date', '2026-07-07');

        $future = $this->assign(['work_shift_id' => $this->night->id, 'start_date' => '2026-07-20'])->json('data.0.id');
        $this->inCompany()->deleteJson("/api/attendance/shift-assignments/{$future}")->assertOk();
    }

    public function test_an_approved_shift_change_stays_unless_hr_removes_it(): void
    {
        $this->inCompany()->putJson('/api/attendance/settings', ['shift_change_approval' => []])->assertOk();
        $this->inCompany($this->workerUser)->postJson('/api/shift-changes', ['work_shift_id' => $this->night->id, 'start_date' => '2026-07-08', 'end_date' => '2026-07-09', 'reason' => 'Swap'])
            ->assertJsonPath('status', 'approved');

        $evening = $this->asCompany(fn () => $this->makeShift('Evening', '14:00', '22:00'));
        $this->inCompany()->postJson('/api/attendance/shift-assignments/preview', ['employee_ids' => [$this->worker->id], 'type' => 'fixed', 'work_shift_id' => $evening->id, 'start_date' => '2026-07-07'])
            ->assertJsonPath('employees.0.kept_shift_changes.0.shift.name', 'Night');
        $this->assign(['work_shift_id' => $evening->id, 'start_date' => '2026-07-07'])->assertCreated();

        $days = $this->myShifts('2026-07-07', '2026-07-10');
        $this->assertSame(['Evening', 'Night', 'Night', 'Evening'], array_column(array_values($days), 'name'));

        $this->assign(['work_shift_id' => $evening->id, 'start_date' => '2026-07-07', 'replace' => true, 'remove_shift_changes' => true])->assertCreated();
        $this->assertSame('Evening', $this->myShifts('2026-07-08', '2026-07-08')['2026-07-08']['name']);
        $this->assertSame(ShiftChangeRequest::STATUS_WITHDRAWN, $this->asCompany(fn () => ShiftChangeRequest::query()->first()->status));
    }

    public function test_a_night_clock_in_after_midnight_counts_for_the_night_that_started_the_day_before(): void
    {
        $this->assign(['work_shift_id' => $this->night->id, 'start_date' => '2026-07-01'])->assertCreated();
        $this->travelTo('2026-07-07 23:20:00'); // 00:20 on 8 July in London

        $this->inCompany($this->workerUser)->postJson('/api/me/clock/in')->assertSuccessful()
            ->assertJsonPath('message', 'Clocked in at 00:20 (Europe/London). Marked late: 2h 20m after the 22:00 shift start.');

        $this->assertSame('2026-07-07', $this->asCompany(fn () => AttendanceRecord::query()->firstOrFail()->work_date->toDateString()));
    }

    public function test_someone_who_manages_shift_schedules_plans_shifts_but_not_attendance_settings(): void
    {
        $scheduler = $this->memberWithRole(Role::EMPLOYEE);
        $this->asCompany(function () use ($scheduler): void {
            $role = Role::query()->create(['key' => 'scheduler', 'name' => 'Shift planner']);
            $role->syncPermissionKeys(['attendance.shifts.manage', 'self.*']);
            StarterRoles::assign(CompanyUser::query()->where('user_id', $scheduler->id)->firstOrFail()->setRelation('company', $this->company), 'scheduler');
        });

        $this->inCompany($scheduler)->postJson('/api/attendance/shift-assignments', ['employee_ids' => [$this->worker->id], 'type' => 'fixed', 'work_shift_id' => $this->night->id, 'start_date' => '2026-07-08'])->assertCreated();
        $this->inCompany($scheduler)->getJson('/api/attendance/schedule?from=2026-07-06&to=2026-07-12')->assertOk();
        $this->inCompany($scheduler)->putJson('/api/attendance/settings', ['shift_change_approval' => []])->assertForbidden();
    }

    public function test_only_one_default_and_a_shift_in_use_cannot_be_removed(): void
    {
        $this->inCompany()->putJson("/api/attendance/shifts/{$this->night->id}", ['is_default' => true])->assertOk()->assertJsonPath('is_default', true);
        $this->assertFalse($this->asCompany(fn () => $this->morning->fresh()->is_default));

        $this->assign(['work_shift_id' => $this->morning->id, 'start_date' => '2026-07-08'])->assertCreated();

        $this->inCompany()->deleteJson("/api/attendance/shifts/{$this->morning->id}")
            ->assertJsonValidationErrors(['shift' => 'Morning is in use by an assignment, rotation or request. Turn it off instead.']);
        $this->inCompany()->putJson("/api/attendance/shifts/{$this->night->id}", ['is_active' => false])
            ->assertJsonValidationErrors(['is_active' => 'Make another shift the default before turning this one off.']);
    }

    public function test_the_schedule_lists_people_in_scope_and_employees_cannot_assign(): void
    {
        $hr = $this->memberWithRole(Role::HR_ADMIN);

        $rows = $this->inCompany($hr)->getJson('/api/attendance/schedule?from=2026-07-06&to=2026-07-12')->assertOk()->json('data');
        $mine = collect($rows)->firstWhere('employee.id', $this->worker->id);
        $this->assertCount(7, $mine['days']);
        $this->assertSame('Morning', $mine['days'][0]['shift']['name']);
        $this->assertFalse($mine['hours_mismatch']); // 8h shift, 8h a day

        $this->inCompany($this->workerUser)->getJson('/api/attendance/schedule?from=2026-07-06&to=2026-07-12')->assertForbidden();
        $this->assign(['work_shift_id' => $this->night->id, 'start_date' => '2026-07-08'])->assertCreated();
        $this->inCompany($this->workerUser)->postJson('/api/attendance/shift-assignments', [
            'employee_ids' => [$this->worker->id], 'type' => 'fixed', 'work_shift_id' => $this->night->id, 'start_date' => '2026-07-08',
        ])->assertForbidden();
    }
}
