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

    public function test_hr_sets_the_work_shift_and_late_grace_period(): void
    {
        $hr = $this->memberWithRole(Role::HR_ADMIN);

        $this->inCompany($hr)->putJson('/api/attendance/settings', ['shift_start_time' => '09:00', 'shift_end_time' => '17:30', 'late_grace_minutes' => 15])
            ->assertOk()
            ->assertJsonPath('shift_start_time', '09:00')
            ->assertJsonPath('shift_end_time', '17:30')
            ->assertJsonPath('late_grace_minutes', 15);

        $this->inCompany($this->employeeUser)->getJson('/api/me/clock')
            ->assertJsonPath('shift', ['start' => '09:00', 'end' => '17:30', 'late_grace_minutes' => 15]);
    }

    public function test_the_shift_needs_both_times_and_employees_cannot_change_it(): void
    {
        $this->inCompany()->putJson('/api/attendance/settings', ['shift_start_time' => '09:00', 'late_grace_minutes' => 5])
            ->assertJsonValidationErrors(['shift_end_time' => 'Enter when the shift ends, or clear both times.']);
        $this->inCompany()->putJson('/api/attendance/settings', ['late_grace_minutes' => 500])->assertJsonValidationErrors('late_grace_minutes');
        $this->inCompany()->putJson('/api/attendance/settings', ['shift_start_time' => null, 'shift_end_time' => null, 'late_grace_minutes' => 0])
            ->assertOk()->assertJsonPath('shift_start_time', null);

        $this->inCompany($this->employeeUser)->putJson('/api/attendance/settings', ['late_grace_minutes' => 60])->assertForbidden();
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
