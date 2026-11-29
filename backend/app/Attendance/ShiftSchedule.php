<?php

namespace App\Attendance;

use App\Models\AttendanceDayShift;
use App\Models\Employee;
use App\Models\ShiftAssignment;
use App\Models\ShiftRotation;
use App\Models\WorkShift;
use App\Tenancy\CurrentCompany;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The one place that answers "which shift does employee X work on date D".
 *
 * In order:
 * 1. An approved shift change covering the date (the newest, if several).
 * 2. The employee's fixed shift or rotation covering the date. Manual assignments never overlap;
 *    should old data overlap, the one starting latest wins. A rotation gives the shift for the date's
 *    place in its cycle (counted from the rotation start date), or a day off.
 * 3. The company's default shift.
 * 4. No shift.
 *
 * Shift times and rotation patterns are read as they were on the date (versions). Finished days keep
 * the result they were first judged with (attendance_day_shifts), so later edits never rewrite history.
 */
class ShiftSchedule
{
    public const SOURCE_DEFAULT = 'default';

    public const SOURCE_ASSIGNED = 'assigned';

    public const SOURCE_ROTATION = 'rotation';

    public const SOURCE_REQUEST = 'request';

    public function __construct(private readonly CurrentCompany $company) {}

    /**
     * @return array<string, mixed>|null
     */
    public function on(Employee $employee, string $date): ?array
    {
        return $this->forEmployees(collect([$employee]), $date, $date)[$employee->id][$date];
    }

    /**
     * Days before this are finished everywhere in the world, so their shift is kept as it was.
     */
    public static function finishedBefore(): string
    {
        return now()->subDay()->toDateString();
    }

    /**
     * @param  Collection<int, Employee>  $employees
     * @return array<string, array<string, array<string, mixed>|null>> employee id => date => shift (null = no shift)
     */
    public function forEmployees(Collection $employees, string $from, string $to): array
    {
        $ids = $employees->pluck('id')->all();
        $dates = collect(CarbonPeriod::create($from, $to))->map(fn ($day): string => $day->toDateString());
        $finishedBefore = self::finishedBefore();

        $kept = $from < $finishedBefore
            ? AttendanceDayShift::query()->whereIn('employee_id', $ids)->whereBetween('work_date', [$from, min($to, $finishedBefore)])->get()
                ->keyBy(fn (AttendanceDayShift $row): string => $row->employee_id.'|'.$row->work_date->toDateString())
            : collect();

        $assignments = ShiftAssignment::query()->whereIn('employee_id', $ids)
            ->where('start_date', '<=', $to)
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', $from))
            ->orderByDesc('start_date')->orderByDesc('created_at')->orderByDesc('id')
            ->get()->groupBy('employee_id');

        $rotations = ShiftRotation::query()->with('versions')->whereIn('id', $assignments->flatten()->pluck('shift_rotation_id')->filter()->unique())->get()->keyBy('id');
        $shifts = WorkShift::query()->with('versions')->get()->keyBy('id');
        $default = $shifts->first(fn (WorkShift $shift): bool => $shift->is_default && $shift->is_active);

        $result = [];
        $toKeep = [];
        foreach ($employees as $employee) {
            $own = $assignments->get($employee->id, collect());
            $requests = $own->where('source', ShiftAssignment::SOURCE_REQUEST)->sortByDesc('created_at');
            $manual = $own->where('source', '!=', ShiftAssignment::SOURCE_REQUEST);

            foreach ($dates as $date) {
                $key = $employee->id.'|'.$date;
                if ($kept->has($key)) {
                    $result[$employee->id][$date] = $kept->get($key)->shift;

                    continue;
                }

                $shift = $this->resolve($requests, $manual, $date, $rotations, $shifts, $default);
                $result[$employee->id][$date] = $shift;

                if ($date < $finishedBefore) {
                    $toKeep[] = [
                        'id' => (string) Str::ulid(), 'company_id' => $this->company->id(), 'employee_id' => $employee->id, 'work_date' => $date,
                        'shift' => $shift === null ? null : json_encode($shift), 'created_at' => now(), 'updated_at' => now(),
                    ];
                }
            }
        }

        foreach (array_chunk($toKeep, 500) as $chunk) {
            AttendanceDayShift::query()->insertOrIgnore($chunk);
        }

        return $result;
    }

    /**
     * Lets HR re-plan past days on purpose (an assignment or shift change from a past date).
     *
     * @param  list<string>|null  $employeeIds  null = everyone
     */
    public static function forgetFinishedDays(string $from, ?array $employeeIds = null): void
    {
        AttendanceDayShift::query()->where('work_date', '>=', $from)
            ->when($employeeIds !== null, fn ($query) => $query->whereIn('employee_id', $employeeIds))
            ->delete();
    }

    /**
     * @param  Collection<int, ShiftAssignment>  $requests  newest first
     * @param  Collection<int, ShiftAssignment>  $manual  latest start first
     * @param  Collection<string, ShiftRotation>  $rotations
     * @param  Collection<string, WorkShift>  $shifts
     * @return array<string, mixed>|null
     */
    private function resolve(Collection $requests, Collection $manual, string $date, Collection $rotations, Collection $shifts, ?WorkShift $default): ?array
    {
        $change = $requests->first(fn (ShiftAssignment $assignment): bool => $assignment->covers($date));
        if ($change !== null && ($shift = $shifts->get($change->work_shift_id)?->toShift($date))) {
            return [...$shift, 'source' => self::SOURCE_REQUEST];
        }

        $assignment = $manual->first(fn (ShiftAssignment $assignment): bool => $assignment->covers($date));

        if ($assignment === null) {
            return ($shift = $default?->toShift($date)) ? [...$shift, 'source' => self::SOURCE_DEFAULT] : null;
        }

        if ($assignment->shift_rotation_id === null) {
            return ($shift = $shifts->get($assignment->work_shift_id)?->toShift($date)) ? [...$shift, 'source' => self::SOURCE_ASSIGNED] : null;
        }

        $rotation = $rotations->get($assignment->shift_rotation_id);
        $given = $rotation?->shiftIdOn($date, $assignment->rotation_start_date ?? $assignment->start_date);

        if ($given === ShiftRotation::OFF) {
            return ['id' => null, 'name' => 'Day off', 'color' => null, 'off' => true, 'rotation' => $rotation->name, 'source' => self::SOURCE_ROTATION];
        }

        return ($shift = $given ? $shifts->get($given)?->toShift($date) : null)
            ? [...$shift, 'rotation' => $rotation->name, 'source' => self::SOURCE_ROTATION]
            : null;
    }
}
