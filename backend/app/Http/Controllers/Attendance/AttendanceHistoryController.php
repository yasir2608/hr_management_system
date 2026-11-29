<?php

namespace App\Http\Controllers\Attendance;

use App\Access\Access;
use App\Attendance\AttendanceDays;
use App\Attendance\Clock;
use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AttendanceHistoryController extends Controller
{
    public function __construct(private readonly Access $access, private readonly Clock $clock, private readonly AttendanceDays $days) {}

    /**
     * The employee's own month, day by day (worked, short, absent, on leave, holiday...).
     */
    public function mine(Request $request): JsonResponse
    {
        $employee = $this->access->employee()?->load('location') ?? abort(404, 'Your account is not linked to an employee record.');

        return response()->json($this->summary($employee, ...$this->month($request)));
    }

    /**
     * Records of people within the viewer's attendance scope.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'employee_id' => ['nullable', 'string'],
        ]);
        $from = $data['from'] ?? now()->startOfWeek()->toDateString();
        $to = $data['to'] ?? now()->toDateString();

        $records = $this->access->scopeFor('attendance.view')->applyByEmployee(AttendanceRecord::query())
            ->with('employee.location')
            ->when($data['employee_id'] ?? null, fn ($query, string $id) => $query->where('employee_id', $id))
            ->whereBetween('work_date', [$from, $to])
            ->orderByDesc('work_date')->orderBy('clock_in_at')
            ->limit(1000)->get();

        // Short or complete, per person and day: one shift a day, so the shift carries its day's status.
        $statuses = [];
        if ($records->isNotEmpty() && Carbon::parse($from)->diffInDays(Carbon::parse($to)) < AttendanceDays::MAX_RANGE_DAYS) {
            foreach ($this->days->forEmployees($records->pluck('employee')->unique('id')->values(), $from, $to) as $employeeId => $days) {
                foreach ($days as $day) {
                    $statuses[$employeeId.'|'.$day['date']] = $day;
                }
            }
        }

        return response()->json([
            'from' => $from,
            'to' => $to,
            'data' => $records->map(function (AttendanceRecord $record) use ($statuses): array {
                $day = $statuses[$record->employee_id.'|'.$record->work_date->toDateString()] ?? null;

                return [
                    ...$this->clock->present($record, $this->clock->timezone($record->employee)),
                    'employee' => ['id' => $record->employee->id, 'full_name' => $record->employee->fullName()],
                    'day_status' => $day['status'] ?? null,
                    'short_by_minutes' => $day['short_by_minutes'] ?? 0,
                    'tags' => $day['tags'] ?? [],
                    'late_by_minutes' => $day['late_by_minutes'] ?? 0,
                    'left_early_by_minutes' => $day['left_early_by_minutes'] ?? 0,
                ];
            })->values(),
            'total_minutes' => (int) $records->sum(fn (AttendanceRecord $record): int => $record->minutes()),
        ]);
    }

    /**
     * One employee's month, for their record page.
     */
    public function forEmployee(Request $request, Employee $employee): JsonResponse
    {
        abort_unless($employee->user_id === auth()->id() || $this->access->scopeFor('attendance.view')->covers($employee), 404);

        return response()->json($this->summary($employee->load('location'), ...$this->month($request)));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function month(Request $request): array
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now()->format('Y-m');
        $start = Carbon::createFromFormat('Y-m-d', "{$month}-01");

        return [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];
    }

    /**
     * Every day of the month with its status; days with nothing to show (days off, days before
     * the person started) are left out.
     *
     * @return array<string, mixed>
     */
    private function summary(Employee $employee, string $from, string $to): array
    {
        $all = $this->days->forEmployee($employee, $from, $to);
        $shown = array_values(array_filter($all, fn (array $day): bool => $day['shifts'] !== [] || ! in_array($day['status'], [AttendanceDays::DAY_OFF, AttendanceDays::NOT_TRACKED, AttendanceDays::UPCOMING], true)));

        return [
            'month' => substr($from, 0, 7),
            'days' => $shown,
            'total_minutes' => (int) collect($all)->sum('minutes'),
            ...AttendanceDays::counts($all),
        ];
    }
}
