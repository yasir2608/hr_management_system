<?php

namespace Tests\Concerns;

use App\Models\CompanyPreference;
use App\Models\CompanySetting;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkShift;

/**
 * Attendance switched on, company in London, an employee with an account and a manager.
 * Use with InteractsWithCompany.
 */
trait SetsUpAttendance
{
    protected Employee $worker;

    protected User $workerUser;

    protected User $workerManager;

    /**
     * A shift with its rules since always (call inside asCompany()).
     *
     * @param  array<string, mixed>  $rules  break_minutes, early_leave_grace_minutes, follows_daylight_saving...
     */
    protected function makeShift(string $name, string $start, string $end, int $grace = 0, bool $default = false, array $rules = []): WorkShift
    {
        $shift = WorkShift::query()->create(['name' => $name, 'is_default' => $default]);
        $shift->setRules(['start_time' => $start, 'end_time' => $end, 'late_grace_minutes' => $grace, 'break_minutes' => 0, 'early_leave_grace_minutes' => 0, 'follows_daylight_saving' => true, ...$rules], null);

        return $shift;
    }

    protected function setUpAttendance(bool $enabled = true): void
    {
        $this->workerUser = $this->memberWithRole('employee');
        $this->workerManager = $this->memberWithRole('manager');

        $this->asCompany(function () use ($enabled): void {
            CompanySetting::query()->create(['timezone' => 'Europe/London', 'currency_code' => 'GBP', 'work_days' => [1, 2, 3, 4, 5]]);
            CompanyPreference::query()->create(['attendance_enabled' => $enabled]);
            $manager = Employee::factory()->create(['user_id' => $this->workerManager->id]);
            $this->worker = Employee::factory()->create(['user_id' => $this->workerUser->id, 'current_manager_id' => $manager->id]);
        });
    }
}
