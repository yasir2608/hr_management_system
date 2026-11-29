<?php

namespace Database\Seeders\MultiCompany;

use App\Approvals\ApprovalEngine;
use App\Attendance\ShiftSchedule;
use App\Company\WorkCalendar;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\CompanyPreference;
use App\Models\CompanySetting;
use App\Models\Employee;
use App\Models\EmployeeStatusHistory;
use App\Models\LeaveRequest;
use App\Models\WorkShift;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Clock-in records from the day attendance was switched on until today, following each
 * person's shift for the day (default, assigned, rotation or approved change) in their own
 * location's time zone, with the UTC offset in force at that moment (so days either side of
 * a daylight saving change are stored correctly).
 *
 * Most days are on time; a stable share are late, short, overtime or missed, and approved
 * leave and holidays have no record. Corrections then go through the approval flow.
 *
 * A correction row: [employee number, kind (missed_shift | missed_clock_out | fix_times),
 * working days ago, requested clock-in "HH:MM", requested clock-out "HH:MM" or null, outcome, reason].
 */
final class AttendanceBuilder
{
    public function __construct(
        private readonly ShiftSchedule $schedule,
        private readonly WorkCalendar $calendar,
        private readonly ApprovalEngine $engine,
        private readonly ApprovalOutcomes $outcomes,
    ) {}

    public function build(SeedContext $context): void
    {
        $preferences = CompanyPreference::current();
        if (! $preferences->attendance_enabled || $preferences->attendance_started_on === null) {
            return;
        }

        $from = $preferences->attendance_started_on->toDateString();
        $today = now()->toDateString();
        $employees = Employee::query()->with('location')
            ->where(fn ($query) => $query->where('current_status', '!=', Employee::STATUS_ENDED)->orWhere('end_date', '>', $from))->get();
        $shifts = $this->schedule->forEmployees($employees, $from, $today);
        $leave = $this->approvedLeave($from, $today);
        $away = EmployeeStatusHistory::query()->where('status', Employee::STATUS_ON_LEAVE)->get()->groupBy('employee_id');
        $splitDays = (bool) $preferences->allow_multiple_clock_ins;
        $rows = [];

        foreach ($employees as $employee) {
            $timezone = $employee->location?->timezone ?: (CompanySetting::current()?->timezone ?? 'UTC');

            foreach (CarbonPeriod::create(max($from, $employee->start_date->toDateString()), $today) as $day) {
                $date = $day->toDateString();
                $shift = $shifts[$employee->id][$date] ?? null;

                if ($shift === null || ($shift['off'] ?? false) || ! $this->calendar->isWorkingDay($date, $employee->current_location_id)
                    || ($employee->end_date !== null && $date >= $employee->end_date->toDateString())
                    || $this->awayOn($away->get($employee->id), $date) || ($leave[$employee->id][$date] ?? null) === 'full') {
                    continue;
                }

                foreach ($this->day($employee, $date, $shift, $timezone, $leave[$employee->id][$date] ?? null, $splitDays, $date === $today) as $row) {
                    $rows[] = $row;
                }
            }
        }

        foreach (array_chunk($rows, 300) as $chunk) {
            AttendanceRecord::query()->insert($chunk);
        }

        foreach ($context->spec['attendance']['corrections'] ?? [] as $correction) {
            $this->correction($context, $correction);
        }
    }

    /**
     * The records for one person on one day (none on a missed day; two when the company allows
     * several clock-ins and the person clocked out for lunch).
     *
     * @param  array<string, mixed>  $shift
     * @return list<array<string, mixed>>
     */
    private function day(Employee $employee, string $date, array $shift, string $timezone, ?string $halfDay, bool $splitDays, bool $isToday): array
    {
        [$start, $end] = WorkShift::window($shift, $date, $timezone);
        $key = $employee->employee_number.$date;
        $roll = SeedContext::pick($key, 100);
        $grace = (int) ($shift['late_grace_minutes'] ?? 0);
        $breakMinutes = (int) ($shift['break_minutes'] ?? 0);

        if ($roll >= 94 && $roll <= 96 && ! $isToday) {
            return []; // absent: no clock-in at all
        }

        $in = $start->copy()->subMinutes(2 + SeedContext::pick($key.'in', 11));
        $out = $end->copy()->addMinutes(SeedContext::pick($key.'out', 16));

        if ($roll >= 66 && $roll < 76) {
            $in = $start->copy()->addMinutes($grace + 8 + SeedContext::pick($key.'late', 33));
        } elseif ($roll >= 76 && $roll < 83) {
            $out = $end->copy()->subMinutes(75 + SeedContext::pick($key.'short', 76));
        } elseif ($roll >= 88 && $roll < 94) {
            $out = $end->copy()->addMinutes(45 + SeedContext::pick($key.'over', 66));
        }

        // Half a day of approved leave: in at midday, or out at midday.
        $middle = $start->copy()->addMinutes(intdiv((int) $start->diffInMinutes($end), 2));
        if ($halfDay === 'morning') {
            $in = $middle->copy()->subMinutes(SeedContext::pick($key.'h', 8));
        } elseif ($halfDay === 'afternoon') {
            $out = $middle->copy()->addMinutes(SeedContext::pick($key.'h', 8));
        }

        if ($isToday) {
            if (now()->lessThan($in->copy()->addMinutes(20))) {
                return [];
            }
            if (now()->lessThan($out)) {
                return [$this->row($employee, $date, $timezone, $in, null, 0)];
            }
        }

        if ($splitDays && $breakMinutes >= 30 && $halfDay === null && SeedContext::pick($key.'split', 3) === 0) {
            $lunch = $middle->copy()->subMinutes(15);

            return [
                $this->row($employee, $date, $timezone, $in, $lunch, 0),
                $this->row($employee, $date, $timezone, $lunch->copy()->addMinutes($breakMinutes + SeedContext::pick($key.'back', 10)), $out, 0),
            ];
        }

        return [$this->row($employee, $date, $timezone, $in, $out, $halfDay === null ? $breakMinutes * 60 + SeedContext::pick($key.'brk', 6) * 60 : 0)];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Employee $employee, string $date, string $timezone, Carbon $in, ?Carbon $out, int $breakSeconds): array
    {
        $ip = '203.0.113.'.(10 + SeedContext::pick($employee->employee_number, 200));

        return [
            'id' => (string) Str::ulid(),
            'company_id' => $employee->company_id,
            'employee_id' => $employee->id,
            'work_date' => $date,
            'clock_in_at' => $in->copy()->utc()->format('Y-m-d H:i:s'),
            'clock_in_timezone' => $timezone,
            'clock_in_utc_offset' => $in->copy()->setTimezone($timezone)->utcOffset(),
            'clock_out_at' => $out?->copy()->utc()->format('Y-m-d H:i:s'),
            'clock_out_timezone' => $out ? $timezone : null,
            'clock_out_utc_offset' => $out?->copy()->setTimezone($timezone)->utcOffset(),
            'break_seconds' => $breakSeconds,
            'source' => 'web',
            'clock_in_ip' => $ip,
            'clock_out_ip' => $out ? $ip : null,
            'created_at' => $in->copy()->utc()->format('Y-m-d H:i:s'),
            'updated_at' => ($out ?? $in)->copy()->utc()->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Approved leave by employee and date: "full", or "morning"/"afternoon" for half days.
     *
     * @return array<string, array<string, string>>
     */
    private function approvedLeave(string $from, string $to): array
    {
        $days = [];

        LeaveRequest::query()->where('status', LeaveRequest::STATUS_APPROVED)->where('start_date', '<=', $to)->where('end_date', '>=', $from)->get()
            ->each(function (LeaveRequest $leave) use (&$days): void {
                foreach (CarbonPeriod::create($leave->start_date, $leave->end_date) as $day) {
                    $date = $day->toDateString();
                    $days[$leave->employee_id][$date] = match (true) {
                        $date === $leave->start_date->toDateString() && $leave->start_half => 'morning',
                        $date === $leave->end_date->toDateString() && $leave->end_half => 'afternoon',
                        default => 'full',
                    };
                }
            });

        return $days;
    }

    /**
     * @param  Collection<int, EmployeeStatusHistory>|null  $periods
     */
    private function awayOn($periods, string $date): bool
    {
        return (bool) $periods?->contains(fn (EmployeeStatusHistory $period): bool => $period->valid_from->toDateString() <= $date
            && ($period->valid_to === null || $period->valid_to->toDateString() > $date));
    }

    /**
     * @param  array<int, mixed>  $row
     */
    private function correction(SeedContext $context, array $row): void
    {
        [$number, $kind, $daysAgo, $requestedIn, $requestedOut, $outcome, $reason] = $row;
        $employee = $context->employee($number)->load('location');
        $timezone = $employee->location?->timezone ?: $context->timezone();
        $date = $context->workingDay(-$daysAgo, $employee->current_location_id, -1);
        $records = AttendanceRecord::query()->where('employee_id', $employee->id)->where('work_date', $date)->orderBy('clock_in_at')->get();

        if ($kind === 'missed_shift') {
            AttendanceRecord::query()->whereKey($records->pluck('id'))->delete();
            $record = null;
        } else {
            $record = $records->first() ?? AttendanceRecord::query()->create($this->row(
                $employee, $date, $timezone,
                Carbon::createFromFormat('Y-m-d H:i', "{$date} {$requestedIn}", $timezone)->addMinutes(35),
                $requestedOut ? Carbon::createFromFormat('Y-m-d H:i', "{$date} {$requestedOut}", $timezone)->subMinutes(20) : null, 1800,
            ));

            if ($kind === 'missed_clock_out') {
                $record->forceFill(['clock_out_at' => null, 'clock_out_timezone' => null, 'clock_out_utc_offset' => null, 'clock_out_ip' => null])->save();
                // Still open: nothing can have been clocked after it.
                if ($outcome !== 'approved' && $outcome !== 'declined') {
                    AttendanceRecord::query()->where('employee_id', $employee->id)->where('clock_in_at', '>', $record->clock_in_at)->delete();
                }
            }
        }

        $in = Carbon::createFromFormat('Y-m-d H:i', "{$date} {$requestedIn}", $timezone);
        $out = $requestedOut === null ? null : Carbon::createFromFormat('Y-m-d H:i', "{$date} {$requestedOut}", $timezone);
        if ($out !== null && $out->lessThanOrEqualTo($in)) {
            $out->addDay();
        }

        $requester = $context->userOf($number) ?? throw new RuntimeException("{$context->company->name}: {$number} needs a login to ask for a correction.");

        SeedContext::actingAs($requester, function () use ($context, $employee, $record, $date, $in, $out, $timezone, $reason, $requester, $kind, $outcome): void {
            $correction = AttendanceCorrection::query()->create([
                'employee_id' => $employee->id,
                'attendance_record_id' => $record?->id,
                'work_date' => $date,
                'original_clock_in_at' => $record?->clock_in_at,
                'original_clock_out_at' => $record?->fresh()->clock_out_at,
                'requested_clock_in_at' => $in->copy()->utc(),
                'requested_clock_out_at' => $out?->copy()->utc(),
                'timezone' => $timezone,
                'reason' => $reason,
                'status' => AttendanceCorrection::STATUS_PENDING,
                'requested_by' => $requester->id,
            ]);

            $approval = $this->engine->submit($correction, 'attendance_correction', $requester, $employee, "Attendance correction for {$employee->fullName()}", [
                'type' => match ($kind) {
                    'missed_shift' => 'Missed punch: no shift recorded',
                    'missed_clock_out' => 'Missed punch: no clock-out recorded',
                    default => 'Fix recorded times',
                },
                'date' => $date,
                'recorded' => $record ? $record->fresh()->localClockIn()?->format('H:i').' – '.($record->fresh()->localClockOut()?->format('H:i') ?? 'no clock-out') : 'Nothing recorded',
                'requested' => $in->format('H:i').' – '.($out?->format('H:i') ?? 'still working'),
                'time_zone' => $timezone,
                'reason' => $reason,
            ], ['manager']);
            $correction->forceFill(['approval_request_id' => $approval->id])->save();

            $this->outcomes->settle($context, $approval, $outcome);
        });
    }
}
