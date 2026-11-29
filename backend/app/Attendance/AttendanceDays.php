<?php

namespace App\Attendance;

use App\Company\WorkCalendar;
use App\Models\AttendanceRecord;
use App\Models\CompanyHoliday;
use App\Models\CompanyPreference;
use App\Models\Employee;
use App\Models\EmployeeJobHistory;
use App\Models\LeaveRequest;
use App\Models\WorkShift;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What each day looks like for an employee: worked in full, short, absent, on leave, a holiday...
 *
 * - A working day is one of the company's work days that is not a holiday for the employee's location.
 * - The committed time for a working day is the employee's daily working hours (8 unless HR set
 *   otherwise), halved by an approved half day of leave. Breaks do not count as worked time.
 * - A day is short when the employee clocked out having worked less than the committed time.
 * - A past working day without any clock-in and without approved full-day leave is absent.
 *   Absences are only counted while the person is employed and from the day the company
 *   switched attendance on.
 * - When the employee has a shift that day (ShiftSchedule), a day is tagged late (clock-in after the start plus the
 *   grace period) and left early (clock-out before the end). Days with half-day leave are not tagged.
 */
class AttendanceDays
{
    public const COMPLETE = 'complete';

    public const SHORT = 'short';

    public const IN_PROGRESS = 'in_progress';

    public const MISSING_CLOCK_OUT = 'missing_clock_out';

    public const ABSENT = 'absent';

    public const ON_LEAVE = 'on_leave';

    public const HOLIDAY = 'holiday';

    public const DAY_OFF = 'day_off';

    public const NOT_CLOCKED_IN = 'not_clocked_in';

    public const UPCOMING = 'upcoming';

    public const NOT_TRACKED = 'not_tracked';

    public const LATE = 'late';

    public const LEFT_EARLY = 'left_early';

    /** The most days one request may cover, so a report stays quick. */
    public const MAX_RANGE_DAYS = 93;

    private const TRACKED_STATUSES = [Employee::STATUS_ACTIVE, Employee::STATUS_ON_LEAVE, Employee::STATUS_ENDED];

    public function __construct(private readonly Clock $clock, private readonly WorkCalendar $calendar, private readonly ShiftSchedule $schedule) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function forEmployee(Employee $employee, string $from, string $to): array
    {
        return $this->forEmployees(collect([$employee]), $from, $to)->get($employee->id, []);
    }

    /**
     * @return array<string, mixed>
     */
    public function day(Employee $employee, string $date): array
    {
        return $this->forEmployee($employee, $date, $date)[0];
    }

    /**
     * @param  Collection<int, Employee>  $employees
     * @return Collection<string, list<array<string, mixed>>> employee id => days in date order
     */
    public function forEmployees(Collection $employees, string $from, string $to): Collection
    {
        EloquentCollection::make($employees->all())->loadMissing('location');
        $ids = $employees->pluck('id');

        $records = AttendanceRecord::query()->whereIn('employee_id', $ids)->whereBetween('work_date', [$from, $to])->orderBy('clock_in_at')->get()
            ->groupBy(fn (AttendanceRecord $record): string => $record->employee_id.'|'.$record->work_date->toDateString());

        $leave = LeaveRequest::query()->with('leaveType')->where('status', LeaveRequest::STATUS_APPROVED)->whereIn('employee_id', $ids)
            ->where('start_date', '<=', $to)->where('end_date', '>=', $from)->get()->groupBy('employee_id');

        $holidays = CompanyHoliday::query()->whereBetween('date', [$from, $to])->get();
        $preferences = CompanyPreference::current();
        $workDays = $this->calendar->workDays();
        $dates = collect(CarbonPeriod::create($from, $to))->map(fn ($day): string => $day->toDateString());
        $shifts = $this->schedule->forEmployees($employees, $from, $to);
        $jobs = EmployeeJobHistory::query()->whereIn('employee_id', $ids)->where('valid_from', '<=', $to)
            ->where(fn ($query) => $query->whereNull('valid_to')->orWhere('valid_to', '>', $from))->get()->groupBy('employee_id');

        return $employees->mapWithKeys(function (Employee $employee) use ($records, $leave, $holidays, $preferences, $workDays, $dates, $shifts, $jobs): array {
            $timezone = $this->clock->timezone($employee);
            $today = now($timezone)->toDateString();
            $ownHolidays = $holidays->filter(fn (CompanyHoliday $holiday): bool => $holiday->location_id === null || $holiday->location_id === $employee->current_location_id)
                ->mapWithKeys(fn (CompanyHoliday $holiday): array => [$holiday->date->toDateString() => $holiday->name]);
            $ownLeave = $leave->get($employee->id, collect());
            $ownJobs = $jobs->get($employee->id, collect());

            $days = $dates->map(fn (string $date): array => $this->build(
                $employee, $date, $today, $timezone,
                $records->get($employee->id.'|'.$date, collect()),
                $ownLeave->first(fn (LeaveRequest $request): bool => $date >= $request->start_date->toDateString() && $date <= $request->end_date->toDateString()),
                $ownHolidays->get($date),
                in_array(Carbon::parse($date)->isoWeekday(), $workDays, true),
                $preferences,
                $shifts[$employee->id][$date] ?? null,
                self::hoursOn($employee, $ownJobs, $date),
            ))->values()->all();

            return [$employee->id => $days];
        });
    }

    /**
     * @param  Collection<int, AttendanceRecord>  $records
     * @return array<string, mixed>
     */
    private function build(Employee $employee, string $date, string $today, string $timezone, Collection $records, ?LeaveRequest $leave, ?string $holiday, bool $isWorkDay, CompanyPreference $preferences, ?array $shift, float $hours): array
    {
        // A rotation decides the person's days: its days off are off, and the days it gives a shift are
        // working days even on the company's days off. Holidays still apply.
        if ($shift !== null && ($shift['source'] ?? null) === ShiftSchedule::SOURCE_ROTATION) {
            $isWorkDay = ! ($shift['off'] ?? false);
        }
        $isWorkingDay = $isWorkDay && $holiday === null;
        $tracked = $preferences->attendance_enabled
            && ($preferences->attendance_started_on === null || $date >= $preferences->attendance_started_on->toDateString())
            && in_array($employee->current_status, self::TRACKED_STATUSES, true)
            && $employee->start_date !== null && $date >= $employee->start_date->toDateString()
            && ($employee->end_date === null || $date <= $employee->end_date->toDateString());

        $leaveShare = $leave === null || ! $isWorkingDay ? 0.0 : self::leaveShare($leave, $date);
        $onLongLeave = $employee->current_status === Employee::STATUS_ON_LEAVE;
        $expected = $isWorkingDay && $tracked && ! $onLongLeave ? (int) round($hours * 60 * (1 - $leaveShare)) : 0;

        $minutes = (int) $records->sum(fn (AttendanceRecord $record): int => $record->minutes());
        $open = $records->first(fn (AttendanceRecord $record): bool => $record->isOpen());

        // With several clock-ins a day allowed, the person may still come back today: the day's
        // total (short or complete, left early) is settled once the date has changed.
        $settlesTomorrow = $preferences->allow_multiple_clock_ins && $date === $today;

        $status = match (true) {
            $open !== null => ($date < $today || $minutes > AttendanceExceptions::OPEN_TOO_LONG_MINUTES) ? self::MISSING_CLOCK_OUT : self::IN_PROGRESS,
            $records->isNotEmpty() && $settlesTomorrow => self::IN_PROGRESS,
            $records->isNotEmpty() => $expected > 0 && $minutes < $expected ? self::SHORT : self::COMPLETE,
            $holiday !== null && $isWorkDay => self::HOLIDAY,
            ! $isWorkDay => self::DAY_OFF,
            $leaveShare >= 1 || ($onLongLeave && $tracked) => self::ON_LEAVE,
            ! $tracked => self::NOT_TRACKED,
            $date > $today => self::UPCOMING,
            $date === $today => self::NOT_CLOCKED_IN,
            default => self::ABSENT,
        };

        [$lateBy, $earlyBy] = $isWorkingDay && $tracked && $leaveShare == 0 && ! ($shift['off'] ?? false) ? $this->againstShift($shift, $date, $timezone, $records) : [0, 0];
        $earlyBy = $settlesTomorrow ? 0 : $earlyBy;

        return [
            'date' => $date,
            'status' => $status,
            // The shift the employee works that day (see ShiftSchedule); late and early are measured against it.
            'shift' => $shift ? collect(WorkShift::withLocalTimes($shift, $date, $timezone))->only(['id', 'name', 'start', 'end', 'local_start', 'local_end', 'color', 'source', 'off', 'rotation'])->all() : null,
            'late_by_minutes' => $lateBy,
            'left_early_by_minutes' => $earlyBy,
            'tags' => array_values(array_filter([$lateBy > 0 ? self::LATE : null, $earlyBy > 0 ? self::LEFT_EARLY : null])),
            'is_working_day' => $isWorkingDay,
            'holiday' => $holiday,
            'leave' => $leave && $leaveShare > 0 ? ['type' => $leave->leaveType?->name, 'half_day' => $leaveShare < 1] : null,
            'expected_minutes' => $expected,
            'minutes' => $minutes,
            'short_by_minutes' => $status === self::SHORT ? $expected - $minutes : 0,
            'shifts' => $records->map(fn (AttendanceRecord $record): array => $this->clock->present($record, $timezone))->values()->all(),
        ];
    }

    /**
     * Minutes late (a clock-in after the shift start plus the grace period; counted from the
     * shift start) and minutes left early (the last clock-out before the shift end).
     * A shift whose end is not after its start runs past midnight; see WorkShift::window() for daylight saving.
     *
     * @param  array{start: string, end: string, late_grace_minutes: int, follows_daylight_saving?: bool}|null  $shift
     * @param  Collection<int, AttendanceRecord>  $records
     * @return array{0: int, 1: int}
     */
    private function againstShift(?array $shift, string $date, string $timezone, Collection $records): array
    {
        if ($shift === null || $records->isEmpty()) {
            return [0, 0];
        }

        [$start, $end] = WorkShift::window($shift, $date, $timezone);

        $firstIn = $records->min('clock_in_at');
        $late = $firstIn !== null && $firstIn->greaterThan($start) ? (int) floor($start->diffInSeconds($firstIn) / 60) : 0;
        $late = $late > ($shift['late_grace_minutes'] ?? 0) ? $late : 0;

        $early = 0;
        if ($records->every(fn (AttendanceRecord $record): bool => ! $record->isOpen())) {
            $lastOut = $records->max('clock_out_at');
            $early = $lastOut->lessThan($end) ? (int) ceil($lastOut->diffInSeconds($end) / 60) : 0;
            $early = $early > ($shift['early_leave_grace_minutes'] ?? 0) ? $early : 0;
        }

        return [$late, $early];
    }

    /**
     * The daily working hours that applied on a date (job history), so a change of hours never
     * changes how earlier days were judged.
     *
     * @param  Collection<int, EmployeeJobHistory>  $jobs
     */
    private static function hoursOn(Employee $employee, Collection $jobs, string $date): float
    {
        $row = $jobs->first(fn (EmployeeJobHistory $job): bool => $job->valid_from->toDateString() <= $date
            && ($job->valid_to === null || $job->valid_to->toDateString() > $date));

        return $row !== null && $row->working_hours_per_day !== null ? (float) $row->working_hours_per_day : $employee->workingHoursPerDay();
    }

    /**
     * How much of a working day the leave takes: 1 for a full day, 0.5 for a half day.
     */
    private static function leaveShare(LeaveRequest $leave, string $date): float
    {
        $start = $leave->start_date->toDateString();
        $end = $leave->end_date->toDateString();

        if ($start === $end) {
            return $leave->start_half || $leave->end_half ? 0.5 : 1.0;
        }

        return ($date === $start && $leave->start_half) || ($date === $end && $leave->end_half) ? 0.5 : 1.0;
    }

    /**
     * Counts for a list of days, for the month summary.
     *
     * @param  list<array<string, mixed>>  $days
     * @return array<string, int>
     */
    public static function counts(array $days): array
    {
        $statuses = collect($days)->countBy('status');

        return [
            'days_worked' => collect($days)->filter(fn (array $day): bool => $day['shifts'] !== [])->count(),
            'short_days' => (int) $statuses->get(self::SHORT, 0),
            'absent_days' => (int) $statuses->get(self::ABSENT, 0),
            'leave_days' => (int) $statuses->get(self::ON_LEAVE, 0),
            'holidays' => (int) $statuses->get(self::HOLIDAY, 0),
            'late_days' => collect($days)->filter(fn (array $day): bool => in_array(self::LATE, $day['tags'], true))->count(),
            'left_early_days' => collect($days)->filter(fn (array $day): bool => in_array(self::LEFT_EARLY, $day['tags'], true))->count(),
        ];
    }
}
