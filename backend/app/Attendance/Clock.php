<?php

namespace App\Attendance;

use App\Models\AttendanceRecord;
use App\Models\CompanyPreference;
use App\Models\CompanySetting;
use App\Models\Employee;
use App\Models\WorkShift;
use App\Support\Activity;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Clocking in and out from the web page.
 */
class Clock
{
    /** How long before a shift starts a clock-in already counts for that shift. */
    public const EARLY_CLOCK_IN_HOURS = 4;

    public function __construct(private readonly LocationRestriction $restriction) {}

    public function status(Employee $employee): array
    {
        $open = $this->openShift($employee);
        $timezone = $this->timezone($employee);
        $preferences = CompanyPreference::current();
        $todayStart = now($timezone)->startOfDay()->utc();

        $today = AttendanceRecord::query()->where('employee_id', $employee->id)->where('clock_in_at', '>=', $todayStart)->get();
        // The attendance day now: the open shift's, or the one a clock-in now would count for (a night shift's start date).
        $workDate = $open?->work_date?->toDateString() ?? $this->workDateFor($employee);
        // Only blocks a new clock-in when the company allows one shift a day.
        $closedToday = $open === null && ! $preferences->allow_multiple_clock_ins ? $this->closedShiftToday($employee, $workDate) : null;
        // Resolved here rather than injected: AttendanceDays itself depends on this class.
        $day = app(AttendanceDays::class)->day($employee, $workDate);

        return [
            'enabled' => (bool) $preferences->attendance_enabled,
            // The employee's own daily hours (8 unless HR set another value).
            'standard_hours_per_day' => $employee->workingHoursPerDay(),
            'restriction' => $this->restriction->describe(),
            'timezone' => $timezone,
            'local_time' => now($timezone)->toIso8601String(),
            'clocked_in' => $open !== null,
            'open_shift' => $open ? $this->present($open, $timezone) : null,
            'minutes_today' => (int) $today->sum(fn (AttendanceRecord $record): int => $record->minutes()),
            // Every clock-in and clock-out today, oldest first.
            'today_shifts' => $today->sortBy('clock_in_at')->map(fn (AttendanceRecord $record): array => $this->present($record, $timezone))->values()->all(),
            // One shift a day (unless the company allows more): once clocked out, the next clock-in is tomorrow.
            'multiple_clock_ins_allowed' => (bool) $preferences->allow_multiple_clock_ins,
            'clocked_out_today' => $closedToday !== null,
            'clocked_out_at_local' => $closedToday?->localClockOut()?->format('Y-m-d H:i'),
            'can_clock_in' => $open === null && $closedToday === null,
            'today' => collect($day)->only(['date', 'status', 'is_working_day', 'holiday', 'leave', 'expected_minutes', 'minutes', 'short_by_minutes', 'late_by_minutes', 'left_early_by_minutes', 'tags'])->all(),
            // Today's shift for this employee (assignment, rotation, approved change or the default).
            'shift' => WorkShift::withLocalTimes(app(ShiftSchedule::class)->on($employee, $workDate), $workDate, $timezone),
        ];
    }

    /**
     * The attendance day a clock-in at this moment belongs to: the day whose shift window (from
     * four hours before the start until the end) contains it, so a Night worker clocking in at
     * 00:20 for a 22:00 shift is counted on the night's start date. Otherwise the local date.
     */
    public function workDateFor(Employee $employee, ?CarbonInterface $moment = null): string
    {
        $timezone = $this->timezone($employee);
        $moment = ($moment ?? now())->copy()->setTimezone($timezone);
        $today = $moment->toDateString();
        $yesterday = $moment->copy()->subDay()->toDateString();
        $tomorrow = $moment->copy()->addDay()->toDateString();
        $shifts = app(ShiftSchedule::class)->forEmployees(collect([$employee]), $yesterday, $tomorrow)[$employee->id];

        foreach ([$today, $yesterday, $tomorrow] as $date) {
            $shift = $shifts[$date] ?? null;
            if ($shift === null || ($shift['off'] ?? false)) {
                continue;
            }

            [$start, $end] = WorkShift::window($shift, $date, $timezone);
            if ($moment->greaterThanOrEqualTo($start->copy()->subHours(self::EARLY_CLOCK_IN_HOURS)) && $moment->lessThanOrEqualTo($end)) {
                return $date;
            }
        }

        return $today;
    }

    /**
     * Today's finished shift, if the employee already clocked out today (local work date).
     */
    public function closedShiftToday(Employee $employee, ?string $workDate = null): ?AttendanceRecord
    {
        return AttendanceRecord::query()->where('employee_id', $employee->id)
            ->where('work_date', $workDate ?? now($this->timezone($employee))->toDateString())
            ->whereNotNull('clock_out_at')->latest('clock_out_at')->first();
    }

    public function in(Employee $employee, Request $request, ?string $note = null): AttendanceRecord
    {
        $this->ensureEnabled();
        $this->restriction->check($employee, $request);

        // Locking the employee row serialises double clicks and two open tabs.
        $record = DB::transaction(function () use ($employee, $request, $note): AttendanceRecord {
            Employee::query()->whereKey($employee->id)->lockForUpdate()->first();
            $open = $this->openShift($employee);

            if ($open !== null) {
                throw new AlreadyClockedIn($open, $this->timezone($employee));
            }

            $workDate = $this->workDateFor($employee);
            $closed = CompanyPreference::current()->allow_multiple_clock_ins ? null : $this->closedShiftToday($employee, $workDate);

            if ($closed !== null) {
                throw new AlreadyClockedOut($closed);
            }

            return AttendanceRecord::query()->create([
                'employee_id' => $employee->id,
                ...self::stamp('clock_in', $this->timezone($employee)),
                'work_date' => $workDate,
                'source' => 'web',
                'note' => $note,
                'clock_in_ip' => $request->ip(),
            ]);
        });

        Activity::record('attendance.clocked_in', "{$employee->fullName()} clocked in", $record);

        return $record;
    }

    public function out(Employee $employee, Request $request, ?string $note = null): AttendanceRecord
    {
        $this->ensureEnabled();
        $this->restriction->check($employee, $request);
        $open = $this->openShift($employee);

        if ($open === null) {
            throw ValidationException::withMessages(['clock' => 'You are not clocked in.']);
        }

        if ($open->break_started_at !== null) {
            $open->forceFill([
                'break_seconds' => (int) $open->break_seconds + (int) $open->break_started_at->diffInSeconds(now()),
                'break_started_at' => null,
            ])->save();
        }

        $open->forceFill([
            ...self::stamp('clock_out', $this->timezone($employee)),
            'clock_out_ip' => $request->ip(),
            'note' => trim(($open->note ? $open->note.' · ' : '').($note ?? '')) ?: null,
        ])->save();

        Activity::record('attendance.clocked_out', "{$employee->fullName()} clocked out", $open);

        return $open;
    }

    public function startBreak(Employee $employee): AttendanceRecord
    {
        $this->ensureEnabled();
        $open = $this->openShift($employee);
        if ($open === null) {
            throw ValidationException::withMessages(['break' => 'Clock in before starting a break.']);
        }
        if ($open->break_started_at !== null) {
            throw ValidationException::withMessages(['break' => 'Your break is already in progress.']);
        }
        $open->forceFill(['break_started_at' => now()])->save();
        Activity::record('attendance.break_started', "{$employee->fullName()} started a break", $open);

        return $open;
    }

    public function endBreak(Employee $employee): AttendanceRecord
    {
        $this->ensureEnabled();
        $open = $this->openShift($employee);
        if ($open === null || $open->break_started_at === null) {
            throw ValidationException::withMessages(['break' => 'There is no break in progress.']);
        }
        $open->forceFill([
            'break_seconds' => (int) $open->break_seconds + (int) $open->break_started_at->diffInSeconds(now()),
            'break_started_at' => null,
        ])->save();
        Activity::record('attendance.break_ended', "{$employee->fullName()} ended a break", $open);

        return $open;
    }

    public function openShift(Employee $employee): ?AttendanceRecord
    {
        return AttendanceRecord::query()->where('employee_id', $employee->id)->whereNull('clock_out_at')->latest('clock_in_at')->first();
    }

    /**
     * The employee's location time zone, or the company's.
     */
    public function timezone(Employee $employee): string
    {
        return $employee->location?->timezone ?: (CompanySetting::current()?->timezone ?: 'UTC');
    }

    /**
     * @return array<string, mixed>
     */
    public function present(AttendanceRecord $record, string $timezone): array
    {
        return [
            'id' => $record->id,
            'clock_in_at' => $record->clock_in_at->toIso8601String(),
            'clock_out_at' => $record->clock_out_at?->toIso8601String(),
            'clock_in_local' => $record->localClockIn()?->format('Y-m-d H:i'),
            'clock_in_timezone' => $record->clock_in_timezone ?? $timezone,
            'work_date' => $record->work_date?->toDateString(),
            'clock_out_local' => $record->localClockOut()?->format('Y-m-d H:i'),
            'minutes' => $record->minutes(),
            'on_break' => $record->break_started_at !== null,
            'break_started_local' => $record->break_started_at?->setTimezone($timezone)->format('Y-m-d H:i'),
            'source' => $record->source,
            'note' => $record->note,
        ];
    }

    /**
     * The moment, plus the time zone and UTC offset in force at that moment.
     *
     * @return array<string, mixed>
     */
    public static function stamp(string $prefix, string $timezone): array
    {
        $now = now();

        return [
            "{$prefix}_at" => $now,
            "{$prefix}_timezone" => $timezone,
            "{$prefix}_utc_offset" => $now->copy()->setTimezone($timezone)->utcOffset(),
        ];
    }

    private function ensureEnabled(): void
    {
        if (! CompanyPreference::current()->attendance_enabled) {
            throw ValidationException::withMessages(['clock' => 'Your company does not use clock in and out in M.Y HRMS.']);
        }
    }
}
