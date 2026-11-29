<?php

namespace App\Employees;

use App\Approvals\ApprovalEngine;
use App\Models\Employee;
use App\Models\EmployeeCompensation;
use App\Models\EmployeeJobHistory;
use App\Models\EmployeeLocationHistory;
use App\Models\EmployeeManagerHistory;
use App\Models\EmployeeStatusHistory;
use App\Models\ShiftChangeRequest;
use App\Models\User;
use App\Models\WorkingHoursChangeRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes effective-dated changes to an employee. Each change closes the current history
 * row and opens a new one, so previous values are kept. When the change is already in
 * force (effective today or earlier) the employee's current_* columns are updated in the
 * same transaction; future-dated changes wait in history until their date.
 */
class EmployeeRecord
{
    /**
     * @param  array{job_title: string, department_id?: ?string, team_id?: ?string, employment_type?: ?string, working_hours_per_day?: numeric-string|float|int|null}  $job  hours left out keep the current value
     */
    public function changeJob(Employee $employee, array $job, string $effectiveFrom, ?string $reason = null, ?User $actor = null): EmployeeJobHistory
    {
        $hours = (float) ($job['working_hours_per_day'] ?? $employee->workingHoursPerDay());

        /** @var EmployeeJobHistory */
        return $this->roll(EmployeeJobHistory::class, $employee, [
            'job_title' => $job['job_title'],
            'department_id' => $job['department_id'] ?? null,
            'team_id' => $job['team_id'] ?? null,
            'employment_type' => $job['employment_type'] ?? null,
            'working_hours_per_day' => $hours,
        ], $effectiveFrom, $reason, $actor, [
            'current_job_title' => $job['job_title'],
            'current_department_id' => $job['department_id'] ?? null,
            'current_team_id' => $job['team_id'] ?? null,
            'current_employment_type' => $job['employment_type'] ?? null,
            'current_working_hours_per_day' => $hours,
        ]);
    }

    /**
     * Every employee has exactly one manager, except one person: the top of the company.
     * A manager must still work here, and reporting lines cannot go round in a loop.
     *
     * @param  Employee|null  $employee  null for someone being added
     */
    public function ensureValidManager(?Employee $employee, ?string $managerId): void
    {
        if ($managerId === null) {
            $top = self::topOfCompany($employee);

            if ($top !== null) {
                throw ValidationException::withMessages(['manager_id' => "Choose a manager. Only the person at the top of the company can be without one, and that is {$top->fullName()}."]);
            }

            return;
        }

        $manager = Employee::query()->find($managerId);

        if ($manager === null) {
            throw ValidationException::withMessages(['manager_id' => 'Choose a manager from this company.']);
        }

        if ($manager->current_status === Employee::STATUS_ENDED) {
            throw ValidationException::withMessages(['manager_id' => "{$manager->fullName()} no longer works here. Choose a current employee."]);
        }

        if ($employee === null) {
            return;
        }

        $seen = [];
        for ($above = $manager; $above !== null && ! isset($seen[$above->id]); $above = $above->manager) {
            if ($above->current_manager_id === $employee->id) {
                throw ValidationException::withMessages(['manager_id' => "{$manager->fullName()} already reports to {$employee->fullName()}, directly or through others. Reporting lines cannot go round in a loop."]);
            }
            $seen[$above->id] = true;
        }
    }

    /**
     * The current employee without a manager (other than the one given), if there is one.
     */
    public static function topOfCompany(?Employee $except = null): ?Employee
    {
        return Employee::query()->whereNull('current_manager_id')->where('current_status', '!=', Employee::STATUS_ENDED)
            ->when($except, fn ($query) => $query->whereKeyNot($except->id))
            ->orderBy('start_date')->first();
    }

    public function changeManager(Employee $employee, ?string $managerId, string $effectiveFrom, ?string $reason = null, ?User $actor = null): ?EmployeeManagerHistory
    {
        if ($managerId === $employee->id) {
            throw ValidationException::withMessages(['manager_id' => 'An employee cannot be their own manager.']);
        }

        $this->ensureValidManager($employee, $managerId);

        if ($managerId === null) {
            $this->closeCurrent(EmployeeManagerHistory::class, $employee, $effectiveFrom);
            $this->applyIfInForce($employee, $effectiveFrom, ['current_manager_id' => null]);

            return null;
        }

        /** @var EmployeeManagerHistory */
        return $this->roll(EmployeeManagerHistory::class, $employee, ['manager_employee_id' => $managerId], $effectiveFrom, $reason, $actor, ['current_manager_id' => $managerId]);
    }

    public function changeLocation(Employee $employee, string $locationId, string $workArrangement, string $effectiveFrom, ?string $reason = null, ?User $actor = null): EmployeeLocationHistory
    {
        /** @var EmployeeLocationHistory */
        return $this->roll(EmployeeLocationHistory::class, $employee, ['location_id' => $locationId, 'work_arrangement' => $workArrangement], $effectiveFrom, $reason, $actor, [
            'current_location_id' => $locationId,
            'current_work_arrangement' => $workArrangement,
        ]);
    }

    public function changeStatus(Employee $employee, string $status, string $effectiveFrom, ?string $reason = null, ?User $actor = null): EmployeeStatusHistory
    {
        $current = [
            'current_status' => $status,
            ...($status === Employee::STATUS_ENDED ? ['end_date' => $effectiveFrom] : []),
        ];

        /** @var EmployeeStatusHistory */
        return $this->roll(EmployeeStatusHistory::class, $employee, ['status' => $status], $effectiveFrom, $reason, $actor, $current);
    }

    /**
     * @param  array{pay_basis: string, amount: numeric-string|float|int, currency: string, frequency: string, hours_per_week?: numeric-string|float|int|null}  $pay
     */
    public function changeCompensation(Employee $employee, array $pay, string $effectiveFrom, ?string $reason = null, ?User $actor = null): EmployeeCompensation
    {
        /** @var EmployeeCompensation */
        return $this->roll(EmployeeCompensation::class, $employee, [
            'pay_basis' => $pay['pay_basis'],
            'amount' => $pay['amount'],
            'currency' => strtoupper($pay['currency']),
            'frequency' => $pay['frequency'],
            'hours_per_week' => $pay['hours_per_week'] ?? null,
        ], $effectiveFrom, $reason, $actor, []);
    }

    /**
     * @param  class-string<Model>  $historyClass
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $currentColumns
     */
    private function roll(string $historyClass, Employee $employee, array $values, string $effectiveFrom, ?string $reason, ?User $actor, array $currentColumns): Model
    {
        $effectiveFrom = Carbon::parse($effectiveFrom)->toDateString();

        return DB::transaction(function () use ($historyClass, $employee, $values, $effectiveFrom, $reason, $actor, $currentColumns): Model {
            $current = $historyClass::query()->where('employee_id', $employee->id)->whereNull('valid_to')->lockForUpdate()->first();

            if ($current !== null && $current->valid_from->toDateString() > $effectiveFrom) {
                throw ValidationException::withMessages([
                    'effective_from' => 'The change must start on or after '.$current->valid_from->toDateString().', when the current value began.',
                ]);
            }

            if ($current !== null && $current->valid_from->toDateString() === $effectiveFrom) {
                // Same start date: correct the current row instead of creating a zero-length one.
                $current->fill([...$values, 'reason' => $reason ?? $current->reason, 'changed_by' => $actor?->id])->save();
                $row = $current;
            } else {
                $current?->forceFill(['valid_to' => $effectiveFrom])->save();
                $row = $historyClass::query()->create([
                    ...$values,
                    'employee_id' => $employee->id,
                    'valid_from' => $effectiveFrom,
                    'reason' => $reason,
                    'changed_by' => $actor?->id,
                ]);
            }

            $this->applyIfInForce($employee, $effectiveFrom, $currentColumns);

            return $row;
        });
    }

    /**
     * @param  class-string<Model>  $historyClass
     */
    private function closeCurrent(string $historyClass, Employee $employee, string $effectiveFrom): void
    {
        $historyClass::query()->where('employee_id', $employee->id)->whereNull('valid_to')
            ->where('valid_from', '<', $effectiveFrom)
            ->update(['valid_to' => $effectiveFrom]);
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    private function applyIfInForce(Employee $employee, string $effectiveFrom, array $columns): void
    {
        if ($columns !== [] && $effectiveFrom <= now()->toDateString()) {
            self::applyCurrent($employee, $columns);
        }
    }

    /**
     * Writes values now in force to the employee's current_* columns and follows up:
     * - a new manager takes over waiting manager approval steps;
     * - someone who has left has their open shift and working-hours requests cancelled.
     *
     * @param  array<string, mixed>  $columns
     */
    public static function applyCurrent(Employee $employee, array $columns): void
    {
        $managerBefore = $employee->current_manager_id;
        $employee->forceFill($columns)->save();

        if (array_key_exists('current_manager_id', $columns) && $managerBefore !== $employee->current_manager_id) {
            app(ApprovalEngine::class)->followManagerChange($employee->unsetRelation('manager'));
        }

        if (($columns['current_status'] ?? null) === Employee::STATUS_ENDED) {
            self::cancelOpenRequests($employee);
        }
    }

    private static function cancelOpenRequests(Employee $employee): void
    {
        $engine = app(ApprovalEngine::class);
        $open = [
            ...ShiftChangeRequest::query()->with('approval')->where('employee_id', $employee->id)->whereIn('status', ShiftChangeRequest::OPEN_STATUSES)->get(),
            ...WorkingHoursChangeRequest::query()->with('approval')->where('employee_id', $employee->id)->whereIn('status', WorkingHoursChangeRequest::OPEN_STATUSES)->get(),
        ];

        foreach ($open as $request) {
            $actor = auth()->user() ?? $request->requester;
            if ($request->approval !== null && $request->approval->isOpen() && $actor !== null) {
                $engine->cancel($request->approval, $actor, "{$employee->fullName()} has left the company.");
            } else {
                $request->forceFill(['status' => 'cancelled', 'decided_at' => now()])->save();
            }
        }
    }
}
