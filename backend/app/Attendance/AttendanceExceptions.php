<?php

namespace App\Attendance;

use App\Access\EmployeeScope;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveRequest;
use Illuminate\Support\Collection;

/**
 * Days that need a look: shifts nobody clocked out of, shifts that look too long or too short,
 * shifts on days of approved leave, days cut short of the committed hours, and working days
 * without any clock-in or approved leave (absent).
 */
class AttendanceExceptions
{
    public const MISSING_CLOCK_OUT = 'missing_clock_out';

    public const LONG_SHIFT = 'long_shift';

    public const SHORT_SHIFT = 'short_shift';

    public const ON_LEAVE = 'worked_on_leave';

    public const SHORT_DAY = 'short_day';

    public const ABSENT = 'absent';

    public const LATE = 'late';

    public const LEFT_EARLY = 'left_early';

    public const LONG_SHIFT_MINUTES = 12 * 60;

    public const SHORT_SHIFT_MINUTES = 15;

    public const OPEN_TOO_LONG_MINUTES = 16 * 60;

    public function __construct(private readonly Clock $clock, private readonly AttendanceDays $days) {}

    /**
     * @return Collection<int, array{type: string, message: string, date: string, record: array<string, mixed>|null, employee: array{id: string, full_name: string}}>
     */
    public function find(EmployeeScope $scope, string $from, string $to): Collection
    {
        $records = $scope->applyByEmployee(AttendanceRecord::query())->with('employee.location')
            ->whereBetween('work_date', [$from, $to])
            ->orderBy('work_date')->get();

        $leave = LeaveRequest::query()->where('status', LeaveRequest::STATUS_APPROVED)
            ->whereIn('employee_id', $records->pluck('employee_id')->unique())
            ->where('start_date', '<=', $to)->where('end_date', '>=', $from)
            ->get()->groupBy('employee_id');

        $fromRecords = $records->flatMap(function (AttendanceRecord $record) use ($leave): array {
            $found = [];
            $timezone = $this->clock->timezone($record->employee);
            $minutes = $record->minutes();
            $localToday = now($record->clock_in_timezone ?? $timezone)->toDateString();

            if ($record->isOpen() && ($record->work_date?->toDateString() < $localToday || $minutes > self::OPEN_TOO_LONG_MINUTES)) {
                $found[] = [self::MISSING_CLOCK_OUT, 'No clock-out recorded for this shift.'];
            }

            if (! $record->isOpen() && $minutes > self::LONG_SHIFT_MINUTES) {
                $found[] = [self::LONG_SHIFT, sprintf('Shift of %dh %02dm is unusually long.', intdiv($minutes, 60), $minutes % 60)];
            }

            if (! $record->isOpen() && $minutes < self::SHORT_SHIFT_MINUTES) {
                $found[] = [self::SHORT_SHIFT, "Shift of {$minutes} minute(s) is unusually short."];
            }

            $date = $record->work_date?->toDateString();
            $onLeave = ($leave[$record->employee_id] ?? collect())->first(fn (LeaveRequest $request): bool => $date >= $request->start_date->toDateString() && $date <= $request->end_date->toDateString());
            if ($onLeave !== null) {
                $found[] = [self::ON_LEAVE, 'Clocked in on a day of approved leave.'];
            }

            return array_map(fn (array $item): array => [
                'type' => $item[0],
                'message' => $item[1],
                'date' => $date,
                'record' => $this->clock->present($record, $timezone),
                'employee' => ['id' => $record->employee->id, 'full_name' => $record->employee->fullName()],
            ], $found);
        });

        $flaggedShort = $fromRecords->where('type', self::SHORT_SHIFT)->map(fn (array $item): string => $item['employee']['id'].'|'.$item['date'])->flip();

        return $fromRecords->concat($this->fromDays($scope, $from, $to, $flaggedShort))
            ->sortBy(fn (array $item): string => $item['date'].'|'.$item['employee']['full_name'])
            ->values();
    }

    /**
     * Absent and short days of everyone in scope.
     *
     * @param  Collection<string, int>  $flaggedShort  person|date already listed as an unusually short shift
     * @return Collection<int, array<string, mixed>>
     */
    private function fromDays(EmployeeScope $scope, string $from, string $to, Collection $flaggedShort): Collection
    {
        $employees = $scope->apply(Employee::query())
            ->whereIn('current_status', [Employee::STATUS_ACTIVE, Employee::STATUS_ENDED])
            ->where('start_date', '<=', $to)
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', $from))
            ->with('location')->get();

        if ($employees->isEmpty()) {
            return collect();
        }

        $byId = $employees->keyBy('id');

        $duration = fn (int $minutes): string => sprintf('%dh %02dm', intdiv($minutes, 60), $minutes % 60);

        return $this->days->forEmployees($employees, $from, $to)->flatMap(fn (array $days, string $employeeId): array => collect($days)
            ->flatMap(function (array $day) use ($employeeId, $flaggedShort, $duration): array {
                $found = [];
                if ($day['status'] === AttendanceDays::ABSENT) {
                    $found[] = [self::ABSENT, 'No clock-in on a working day and no approved leave.'];
                }
                if ($day['status'] === AttendanceDays::SHORT && ! $flaggedShort->has($employeeId.'|'.$day['date'])) {
                    $found[] = [self::SHORT_DAY, 'Worked '.$duration($day['short_by_minutes']).' less than the committed '.$duration($day['expected_minutes']).'.'];
                }
                if ($day['late_by_minutes'] > 0) {
                    $found[] = [self::LATE, 'Clocked in '.$duration($day['late_by_minutes']).' after the shift start.'];
                }
                if ($day['left_early_by_minutes'] > 0) {
                    $found[] = [self::LEFT_EARLY, 'Clocked out '.$duration($day['left_early_by_minutes']).' before the shift end.'];
                }

                return array_map(fn (array $item): array => ['type' => $item[0], 'message' => $item[1], 'day' => $day], $found);
            })
            ->map(fn (array $item): array => [
                'type' => $item['type'],
                'message' => $item['message'],
                'date' => $item['day']['date'],
                'record' => $item['day']['shifts'][0] ?? null,
                'employee' => ['id' => $employeeId, 'full_name' => $byId[$employeeId]->fullName()],
            ])->values()->all());
    }
}
