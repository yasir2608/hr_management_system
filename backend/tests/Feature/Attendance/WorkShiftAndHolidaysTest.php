<?php

namespace Tests\Feature\Attendance;

use App\Models\CompanyHoliday;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithCompany;
use Tests\Concerns\SetsUpLeave;
use Tests\TestCase;

class WorkShiftAndHolidaysTest extends TestCase
{
    use InteractsWithCompany, RefreshDatabase, SetsUpLeave;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-01 10:00:00');
        $this->setUpCompany();
        $this->setUpLeave();
    }

    public function test_hr_adds_a_shift_that_becomes_the_default_for_everyone(): void
    {
        $hr = $this->memberWithRole(Role::HR_ADMIN);

        $this->inCompany($hr)->postJson('/api/attendance/shifts', ['name' => 'Day', 'start_time' => '09:00', 'end_time' => '17:30', 'late_grace_minutes' => 15])
            ->assertCreated()
            ->assertJsonPath('is_default', true)
            ->assertJsonPath('follows_daylight_saving', true);

        $this->inCompany($this->employeeUser)->getJson('/api/me/clock')
            ->assertJsonPath('shift.name', 'Day')
            ->assertJsonPath('shift.start', '09:00')
            ->assertJsonPath('shift.end', '17:30')
            ->assertJsonPath('shift.late_grace_minutes', 15)
            ->assertJsonPath('shift.source', 'default');
    }

    public function test_a_shift_needs_different_times_and_employees_cannot_add_one(): void
    {
        $this->inCompany()->postJson('/api/attendance/shifts', ['name' => 'Odd', 'start_time' => '09:00', 'end_time' => '09:00', 'late_grace_minutes' => 5])
            ->assertJsonValidationErrors(['end_time' => 'The shift must end at a different time from when it starts.']);
        $this->inCompany()->postJson('/api/attendance/shifts', ['name' => 'Odd', 'start_time' => '09:00', 'end_time' => '17:00', 'late_grace_minutes' => 500])
            ->assertJsonValidationErrors('late_grace_minutes');

        $this->inCompany($this->employeeUser)->postJson('/api/attendance/shifts', ['name' => 'Mine', 'start_time' => '09:00', 'end_time' => '17:00', 'late_grace_minutes' => 0])->assertForbidden();
        $this->inCompany($this->employeeUser)->putJson('/api/attendance/settings', ['allow_multiple_clock_ins' => true])->assertForbidden();
    }

    public function test_holidays_are_added_once_and_skipped_when_counting_leave(): void
    {
        $this->inCompany()->postJson('/api/company/holidays', ['date' => '2026-07-08', 'name' => 'Founders day'])->assertCreated();
        $this->inCompany()->postJson('/api/company/holidays', ['date' => '2026-07-08', 'name' => 'Again'])
            ->assertJsonValidationErrors(['date' => 'Founders day is already on this day.']);

        $this->inCompany()->getJson('/api/company/holidays?year=2026')->assertJsonPath('data.0.name', 'Founders day');

        // 6–10 July is five working days, less the holiday.
        $this->inCompany($this->employeeUser)->postJson('/api/leave/days-preview', ['start_date' => '2026-07-06', 'end_date' => '2026-07-10'])->assertJsonPath('days', 4);
        $this->requestLeave()->assertCreated()->assertJsonPath('request.days', '4.00');
    }

    public function test_holidays_can_be_removed_and_employees_cannot_add_them(): void
    {
        $id = $this->inCompany()->postJson('/api/company/holidays', ['date' => '2026-12-25', 'name' => 'Christmas Day'])->json('id');
        $this->inCompany($this->employeeUser)->postJson('/api/company/holidays', ['date' => '2026-12-26', 'name' => 'Boxing Day'])->assertForbidden();

        $this->inCompany()->deleteJson("/api/company/holidays/{$id}")->assertOk();
        $this->assertSame(0, $this->asCompany(fn () => CompanyHoliday::query()->count()));
    }
}
