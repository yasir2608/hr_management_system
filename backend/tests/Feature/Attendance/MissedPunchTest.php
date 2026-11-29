<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithCompany;
use Tests\Concerns\SetsUpAttendance;
use Tests\TestCase;

class MissedPunchTest extends TestCase
{
    use InteractsWithCompany, RefreshDatabase, SetsUpAttendance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-08 11:00:00');
        $this->setUpCompany();
        $this->setUpAttendance();
    }

    private function ask(array $body): TestResponse
    {
        return $this->inCompany($this->workerUser)->postJson('/api/me/attendance/corrections', ['reason' => 'Forgot', ...$body]);
    }

    public function test_each_kind_of_request_is_named(): void
    {
        $open = $this->asCompany(fn () => AttendanceRecord::query()->create(['employee_id' => $this->worker->id, 'work_date' => '2026-07-06', 'clock_in_at' => '2026-07-06 08:00:00']));
        $closed = $this->asCompany(fn () => AttendanceRecord::query()->create(['employee_id' => $this->worker->id, 'work_date' => '2026-07-07', 'clock_in_at' => '2026-07-07 08:00:00', 'clock_out_at' => '2026-07-07 16:00:00']));

        $this->ask(['attendance_record_id' => $open->id, 'work_date' => '2026-07-06', 'clock_in' => '09:00', 'clock_out' => '17:00'])->assertCreated();
        $this->ask(['attendance_record_id' => $closed->id, 'work_date' => '2026-07-07', 'clock_in' => '08:30', 'clock_out' => '17:00'])->assertCreated();
        $this->ask(['work_date' => '2026-07-03', 'clock_in' => '09:00', 'clock_out' => '17:00'])->assertCreated();

        $kinds = collect($this->inCompany($this->workerUser)->getJson('/api/me/attendance/corrections')->json('data'))->pluck('kind', 'work_date')->sortKeys()->all();
        $this->assertSame(['2026-07-03' => 'missed_shift', '2026-07-06' => 'missed_clock_out', '2026-07-07' => 'time_fix'], $kinds);
    }

    public function test_a_missed_punch_on_a_day_with_a_shift_must_fix_that_shift(): void
    {
        $this->asCompany(fn () => AttendanceRecord::query()->create(['employee_id' => $this->worker->id, 'work_date' => '2026-07-07', 'clock_in_at' => '2026-07-07 08:00:00', 'clock_out_at' => '2026-07-07 12:00:00']));

        $this->ask(['work_date' => '2026-07-07', 'clock_in' => '13:00', 'clock_out' => '17:00'])
            ->assertJsonValidationErrors(['work_date' => 'There is already a shift on this day. Ask to correct that shift instead.']);
    }

    public function test_a_past_day_needs_a_clock_out_and_a_day_can_only_be_reported_once(): void
    {
        $this->ask(['work_date' => '2026-07-07', 'clock_in' => '09:00'])
            ->assertJsonValidationErrors(['clock_out' => 'Enter the time you finished work.']);

        $this->ask(['work_date' => '2026-07-07', 'clock_in' => '09:00', 'clock_out' => '17:00'])->assertCreated();
        $this->ask(['work_date' => '2026-07-07', 'clock_in' => '09:30', 'clock_out' => '17:00'])
            ->assertJsonValidationErrors(['work_date' => 'A missed punch for this day is already waiting for a decision.']);
    }

    public function test_a_forgotten_clock_in_today_can_be_reported_while_still_working(): void
    {
        $this->ask(['work_date' => '2026-07-08', 'clock_in' => '09:00'])->assertCreated();
    }
}
