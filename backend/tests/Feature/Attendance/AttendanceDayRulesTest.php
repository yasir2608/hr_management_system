<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\CompanyHoliday;
use App\Models\CompanyPreference;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Location;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithCompany;
use Tests\Concerns\SetsUpAttendance;
use Tests\TestCase;

/**
 * Short days, absences, holidays, and late / left-early tags against the company's work shift.
 */
class AttendanceDayRulesTest extends TestCase
{
    use InteractsWithCompany, RefreshDatabase, SetsUpAttendance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-10 11:00:00'); // Friday, 12:00 in London
        $this->setUpCompany();
        $this->setUpAttendance();
        $this->asCompany(function (): void {
            $this->worker->forceFill(['start_date' => '2020-01-01'])->save();
            CompanyPreference::query()->firstOrFail()->forceFill(['attendance_started_on' => '2026-07-01'])->save();
        });
    }

    /**
     * Times are UTC; London is UTC+1 in July.
     */
    private function shift(string $date, string $in, ?string $out): void
    {
        $this->asCompany(fn () => AttendanceRecord::query()->create([
            'employee_id' => $this->worker->id, 'work_date' => $date, 'clock_in_at' => "{$date} {$in}", 'clock_out_at' => $out ? "{$date} {$out}" : null,
            'clock_in_timezone' => 'Europe/London', 'clock_in_utc_offset' => 60,
        ]));
    }

    private function leave(string $start, string $end, bool $startHalf = false): void
    {
        $this->asCompany(function () use ($start, $end, $startHalf): void {
            $type = LeaveType::query()->firstOrCreate(['code' => 'AL'], ['name' => 'Annual leave']);
            LeaveRequest::query()->create([
                'employee_id' => $this->worker->id, 'leave_type_id' => $type->id, 'start_date' => $start, 'end_date' => $end, 'start_half' => $startHalf,
                'days' => 1, 'status' => LeaveRequest::STATUS_APPROVED, 'requested_by' => $this->workerUser->id,
            ]);
        });
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function month(): array
    {
        return collect($this->inCompany($this->workerUser)->getJson('/api/me/attendance?month=2026-07')->assertOk()->json('days'))->keyBy('date')->all();
    }

    private function useShift(string $start, string $end, int $grace): void
    {
        $this->asCompany(fn () => CompanyPreference::query()->firstOrFail()->forceFill(['shift_start_time' => $start, 'shift_end_time' => $end, 'late_grace_minutes' => $grace])->save());
    }

    public function test_a_day_cut_short_of_the_daily_hours_is_short_and_a_full_day_is_complete(): void
    {
        $this->shift('2026-07-06', '08:00:00', '14:00:00'); // 6h of 8h
        $this->shift('2026-07-07', '08:00:00', '16:30:00'); // 8.5h

        $days = $this->month();

        $this->assertSame('short', $days['2026-07-06']['status']);
        $this->assertSame(120, $days['2026-07-06']['short_by_minutes']);
        $this->assertSame(480, $days['2026-07-06']['expected_minutes']);
        $this->assertSame('complete', $days['2026-07-07']['status']);
    }

    public function test_breaks_do_not_count_towards_the_committed_hours(): void
    {
        $this->shift('2026-07-06', '08:00:00', '16:00:00');
        $this->asCompany(fn () => AttendanceRecord::query()->firstOrFail()->forceFill(['break_seconds' => 1800])->save());

        $this->assertSame(30, $this->month()['2026-07-06']['short_by_minutes']);
    }

    public function test_working_days_without_a_clock_in_or_approved_leave_are_absent(): void
    {
        $this->shift('2026-07-06', '08:00:00', '16:00:00');
        $this->leave('2026-07-07', '2026-07-07');
        $this->asCompany(fn () => CompanyHoliday::query()->create(['date' => '2026-07-08', 'name' => 'Founders day']));

        $days = $this->month();

        $this->assertSame('on_leave', $days['2026-07-07']['status']);
        $this->assertSame('holiday', $days['2026-07-08']['status']);
        $this->assertSame('Founders day', $days['2026-07-08']['holiday']);
        $this->assertSame('absent', $days['2026-07-09']['status']);
        $this->assertSame('not_clocked_in', $days['2026-07-10']['status'], 'Today is not over yet.');
        $this->assertArrayNotHasKey('2026-07-04', $days, 'Weekends are left out.');
        $this->assertArrayNotHasKey('2026-07-13', $days, 'The future is left out.');

        $summary = $this->inCompany($this->workerUser)->getJson('/api/me/attendance?month=2026-07')->json();
        // 1–3 July and 9 July.
        $this->assertSame(4, $summary['absent_days']);
        $this->assertSame(1, $summary['leave_days']);
        $this->assertSame(1, $summary['holidays']);
    }

    public function test_absences_are_not_counted_before_attendance_was_switched_on_or_before_the_person_started(): void
    {
        $this->asCompany(fn () => $this->worker->forceFill(['start_date' => '2026-07-08'])->save());

        $days = $this->month();

        $this->assertArrayNotHasKey('2026-07-01', $days);
        $this->assertArrayNotHasKey('2026-07-07', $days);
        $this->assertSame('absent', $days['2026-07-08']['status']);

        $this->inCompany($this->workerUser)->getJson('/api/me/attendance?month=2026-06')->assertJsonPath('absent_days', 0);
    }

    public function test_a_half_day_of_leave_halves_the_committed_hours(): void
    {
        $this->leave('2026-07-06', '2026-07-06', startHalf: true);
        $this->shift('2026-07-06', '11:00:00', '15:00:00'); // 4h

        $day = $this->month()['2026-07-06'];

        $this->assertSame(240, $day['expected_minutes']);
        $this->assertSame('complete', $day['status']);
        $this->assertSame(['type' => 'Annual leave', 'half_day' => true], $day['leave']);
    }

    public function test_holidays_for_another_location_do_not_apply(): void
    {
        $this->asCompany(function (): void {
            $location = Location::query()->create(['name' => 'New York', 'code' => 'NY', 'country_code' => 'US', 'timezone' => 'America/New_York']);
            CompanyHoliday::query()->create(['date' => '2026-07-09', 'name' => 'Local day', 'location_id' => $location->id]);
        });

        $this->assertSame('absent', $this->month()['2026-07-09']['status']);
    }

    public function test_a_clock_in_within_the_grace_period_is_not_late_and_after_it_is(): void
    {
        $this->useShift('09:00', '17:00', 15);
        $this->shift('2026-07-06', '08:15:00', '16:00:00'); // 09:15 – 17:00 London
        $this->shift('2026-07-07', '08:20:00', '15:30:00'); // 09:20 – 16:30 London

        $days = $this->month();

        $this->assertSame([], $days['2026-07-06']['tags']);
        $this->assertSame(['late', 'left_early'], $days['2026-07-07']['tags']);
        $this->assertSame(20, $days['2026-07-07']['late_by_minutes']);
        $this->assertSame(30, $days['2026-07-07']['left_early_by_minutes']);

        $summary = $this->inCompany($this->workerUser)->getJson('/api/me/attendance?month=2026-07')->json();
        $this->assertSame(1, $summary['late_days']);
        $this->assertSame(1, $summary['left_early_days']);
    }

    public function test_a_night_shift_ends_the_next_morning(): void
    {
        $this->useShift('22:00', '06:00', 0);
        $this->asCompany(fn () => AttendanceRecord::query()->create([
            'employee_id' => $this->worker->id, 'work_date' => '2026-07-06', 'clock_in_at' => '2026-07-06 21:00:00', 'clock_out_at' => '2026-07-07 05:00:00',
            'clock_in_timezone' => 'Europe/London', 'clock_in_utc_offset' => 60,
        ]));

        $this->assertSame([], $this->month()['2026-07-06']['tags']);
    }

    public function test_clocking_in_late_and_out_early_says_so(): void
    {
        $this->useShift('09:00', '17:00', 10);
        $this->travelTo('2026-07-10 08:25:00'); // 09:25 London

        $this->inCompany($this->workerUser)->postJson('/api/me/clock/in')->assertCreated()
            ->assertJsonPath('message', 'Clocked in at 09:25 (Europe/London). Marked late: 0h 25m after the 09:00 shift start.')
            ->assertJsonPath('today.tags', ['late']);

        $this->travelTo('2026-07-10 14:25:00'); // 15:25 London, 6h worked
        $this->inCompany($this->workerUser)->postJson('/api/me/clock/out')->assertOk()
            ->assertJsonPath('message', 'Clocked out at 15:25. Shift: 6h 00m. Today is marked short: 2h 00m under your 8h 00m. Marked as leaving early: the shift ends at 17:00.')
            ->assertJsonPath('today.status', 'short')
            ->assertJsonPath('today.tags', ['late', 'left_early']);
    }

    public function test_with_several_clock_ins_a_day_the_total_is_settled_after_the_day_ends(): void
    {
        $this->useShift('09:00', '17:00', 0);
        $this->asCompany(fn () => CompanyPreference::query()->firstOrFail()->forceFill(['allow_multiple_clock_ins' => true])->save());
        $this->shift('2026-07-10', '08:00:00', '10:00:00'); // 09:00 – 11:00 London
        $this->shift('2026-07-10', '10:30:00', '11:00:00'); // 11:30 – 12:00 London

        $today = $this->month()['2026-07-10'];
        $this->assertSame('in_progress', $today['status'], 'They may still come back today.');
        $this->assertSame(150, $today['minutes']);
        $this->assertCount(2, $today['shifts']);
        $this->assertSame([], $today['tags']);

        $this->travelTo('2026-07-11 09:00:00');
        $settled = $this->month()['2026-07-10'];
        $this->assertSame('short', $settled['status']);
        $this->assertSame(330, $settled['short_by_minutes']);
        $this->assertSame(['left_early'], $settled['tags']);
    }

    public function test_reviewers_see_absences_short_days_and_late_arrivals_as_exceptions(): void
    {
        $this->useShift('09:00', '17:00', 0);
        $this->shift('2026-07-06', '08:30:00', '14:00:00');
        $this->shift('2026-07-07', '08:00:00', '16:00:00');

        $types = collect($this->inCompany()->getJson('/api/attendance/exceptions?from=2026-07-06&to=2026-07-09')->assertOk()->json('data'))
            ->where('employee.id', $this->worker->id)
            ->map(fn (array $item) => $item['date'].' '.$item['type'])->values()->all();

        $this->assertSame(['2026-07-06 short_day', '2026-07-06 late', '2026-07-06 left_early', '2026-07-08 absent', '2026-07-09 absent'], $types);
    }

    public function test_the_exceptions_period_is_limited(): void
    {
        $this->inCompany()->getJson('/api/attendance/exceptions?from=2026-01-01&to=2026-07-09')->assertJsonValidationErrors('to');
    }
}
