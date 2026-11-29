<?php

namespace App\Http\Controllers\Attendance;

use App\Access\Access;
use App\Approvals\ApprovalChain;
use App\Attendance\Clock;
use App\Attendance\ShiftSchedule;
use App\Http\Controllers\Controller;
use App\Models\CompanyPreference;
use App\Models\CompanySetting;
use App\Models\Employee;
use App\Models\ShiftAssignment;
use App\Models\ShiftChangeRequest;
use App\Models\ShiftRotation;
use App\Models\WorkShift;
use App\Support\Activity;
use App\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Who works which shift. People who manage shift schedules give employees a fixed shift or a
 * rotation from a date (optionally until a date).
 *
 * - Manual assignments never overlap: saving one that overlaps shows the clash first, and with
 *   "replace" older ones are ended (or split around it, or trimmed) so the new one fits.
 * - Approved shift changes inside the period stay in place unless HR chooses to remove them.
 * - An assignment that has started is ended, not deleted, so history keeps it.
 */
class ShiftAssignmentController extends Controller
{
    /** The most days the schedule shows at once. */
    public const MAX_SCHEDULE_DAYS = 42;

    public function __construct(private readonly Access $access, private readonly ShiftSchedule $schedule) {}

    /**
     * The shift each person in the viewer's attendance scope works per day.
     */
    public function schedule(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $this->ensureRange($data['from'], $data['to']);

        $employees = $this->viewScope()
            ->whereIn('current_status', [Employee::STATUS_ACTIVE, Employee::STATUS_ON_LEAVE, Employee::STATUS_ONBOARDING])
            ->when($data['search'] ?? null, fn ($query, string $search) => $query->where(fn ($inner) => $inner
                ->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")->orWhere('preferred_name', 'like', "%{$search}%")))
            ->orderBy('first_name')->orderBy('last_name')->limit(300)->get();

        $shifts = $this->schedule->forEmployees($employees, $data['from'], $data['to']);
        $today = self::today();
        $todayShifts = $this->schedule->forEmployees($employees, $today, $today);
        $current = $this->currentManual($employees->pluck('id')->all());

        return response()->json([
            'from' => $data['from'],
            'to' => $data['to'],
            'can_manage' => $this->canManageAny(),
            'data' => $employees->map(function (Employee $employee) use ($shifts, $todayShifts, $current, $today): array {
                $todayShift = $todayShifts[$employee->id][$today] ?? null;
                $hoursMinutes = (int) round($employee->workingHoursPerDay() * 60);

                return [
                    'employee' => ['id' => $employee->id, 'full_name' => $employee->fullName(), 'job_title' => $employee->current_job_title, 'working_hours_per_day' => $employee->workingHoursPerDay()],
                    // Fixed shift or rotation today (null = the default shift).
                    'current' => ($assignment = $current->get($employee->id)) ? self::present($assignment) : null,
                    // The shift's working time (length less break) differs from the person's daily hours.
                    'hours_mismatch' => $todayShift !== null && ! ($todayShift['off'] ?? false) && isset($todayShift['working_minutes']) && $todayShift['working_minutes'] !== $hoursMinutes,
                    'can_manage' => $this->canManage($employee),
                    'days' => collect($shifts[$employee->id] ?? [])->map(fn (?array $shift, string $date): array => [
                        'date' => $date,
                        'shift' => self::summary($shift),
                    ])->values()->all(),
                ];
            })->values(),
        ]);
    }

    /**
     * The signed-in employee's shifts per day (the next two weeks unless asked otherwise).
     */
    public function mine(Request $request): JsonResponse
    {
        $employee = $this->access->employee() ?? abort(404, 'Your account is not linked to an employee record.');
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $from = $data['from'] ?? self::today();
        $to = $data['to'] ?? Carbon::parse($from)->addDays(13)->toDateString();
        $this->ensureRange($from, $to);
        $timezone = app(Clock::class)->timezone($employee->loadMissing('location'));

        return response()->json([
            'from' => $from,
            'to' => $to,
            'timezone' => $timezone,
            'current' => ($assignment = $this->currentManual([$employee->id])->get($employee->id)) ? self::present($assignment) : null,
            'working_hours_per_day' => $employee->workingHoursPerDay(),
            // Who approves each kind of request, in words, for the request forms.
            'approvals' => [
                'shift_change' => ApprovalChain::describe(CompanyPreference::current()->shiftChangeApproval()),
                'working_hours_change' => ApprovalChain::describe(CompanyPreference::current()->workingHoursChangeApproval()),
            ],
            'days' => collect($this->schedule->forEmployees(collect([$employee]), $from, $to)[$employee->id])
                ->map(fn (?array $shift, string $date): array => ['date' => $date, 'shift' => self::summary(WorkShift::withLocalTimes($shift, $date, $timezone))])->values(),
        ]);
    }

    /**
     * One employee's assignments, newest first.
     */
    public function index(Request $request): JsonResponse
    {
        $employee = Employee::query()->findOrFail($request->validate(['employee_id' => ['required', 'string']])['employee_id']);
        abort_unless($employee->user_id === auth()->id() || $this->access->scopeFor('attendance.view')->covers($employee) || $this->canManage($employee), 404);

        return response()->json([
            'can_manage' => $this->canManage($employee),
            'data' => ShiftAssignment::query()->with(['shift', 'rotation'])->where('employee_id', $employee->id)
                ->orderByDesc('start_date')->orderByDesc('created_at')->limit(100)->get()->map(fn (ShiftAssignment $assignment): array => self::present($assignment)),
        ]);
    }

    /**
     * What saving would change: overlapping assignments that would be replaced and approved shift
     * changes inside the period (kept unless removed).
     */
    public function preview(Request $request, CurrentCompany $company): JsonResponse
    {
        $data = $this->validated($request, $company);

        return response()->json([
            'starts_in_past' => $data['start_date'] < self::today(),
            'employees' => $this->clashes($data)->values(),
        ]);
    }

    /**
     * Gives one or more employees a fixed shift or a rotation.
     */
    public function store(Request $request, CurrentCompany $company): JsonResponse
    {
        $data = $this->validated($request, $company);
        $replace = $request->boolean('replace');
        $removeChanges = $request->boolean('remove_shift_changes');
        $clashes = $this->clashes($data);

        if (! $replace && $clashes->contains(fn (array $row): bool => $row['overlaps'] !== [])) {
            $names = $clashes->filter(fn (array $row): bool => $row['overlaps'] !== [])->pluck('employee.full_name')->take(5)->implode(', ');
            throw ValidationException::withMessages(['employee_ids' => "Some people already have a shift or rotation in this period ({$names}). Choose Replace to end those first."]);
        }

        $isRotation = $data['type'] === 'rotation';
        $label = $isRotation ? ShiftRotation::query()->find($data['shift_rotation_id'])->name : WorkShift::query()->find($data['work_shift_id'])->name;
        $userId = $request->user()->id;

        $assignments = DB::transaction(function () use ($data, $isRotation, $replace, $removeChanges, $userId): Collection {
            return collect($data['employee_ids'])->map(function (string $employeeId) use ($data, $isRotation, $replace, $removeChanges, $userId): ShiftAssignment {
                if ($replace) {
                    $this->makeRoom($employeeId, $data['start_date'], $data['end_date'] ?? null);
                }
                if ($removeChanges) {
                    $this->withdrawChanges($employeeId, $data['start_date'], $data['end_date'] ?? null, $userId);
                }

                return ShiftAssignment::query()->create([
                    'employee_id' => $employeeId,
                    'work_shift_id' => $isRotation ? null : $data['work_shift_id'],
                    'shift_rotation_id' => $isRotation ? $data['shift_rotation_id'] : null,
                    // A rotation's cycle counts from its own start date unless HR sets another (to keep teams in step).
                    'rotation_start_date' => $isRotation ? ($data['rotation_start_date'] ?? $data['start_date']) : null,
                    'start_date' => $data['start_date'],
                    'end_date' => $data['end_date'] ?? null,
                    'source' => ShiftAssignment::SOURCE_MANUAL,
                    'created_by' => $userId,
                ]);
            });
        });

        // An assignment from a past date re-plans those days on purpose.
        if ($data['start_date'] < ShiftSchedule::finishedBefore()) {
            ShiftSchedule::forgetFinishedDays($data['start_date'], $data['employee_ids']);
        }

        $count = $assignments->count();
        Activity::record('attendance.shift_assigned', ($isRotation ? "Rotation {$label}" : "Shift {$label}")." given to {$count} employee(s) from {$data['start_date']}", $assignments->first(), [
            'employee_ids' => $data['employee_ids'], 'replace' => $replace, 'removed_shift_changes' => $removeChanges,
        ]);

        return response()->json([
            'data' => $assignments->map(fn (ShiftAssignment $assignment): array => self::present($assignment->load(['shift', 'rotation']))),
            'message' => $count === 1 ? "{$label} assigned." : "{$label} assigned to {$count} employees.",
        ], 201);
    }

    /**
     * Ends an assignment on a date (it stays in history up to that day).
     */
    public function end(Request $request, ShiftAssignment $assignment): JsonResponse
    {
        $this->ensureManageable($assignment);
        $endDate = $request->validate(['end_date' => ['required', 'date_format:Y-m-d']])['end_date'];

        if ($endDate < $assignment->start_date->toDateString()) {
            throw ValidationException::withMessages(['end_date' => 'The end date must be on or after the start date ('.$assignment->start_date->toDateString().').']);
        }

        $before = $assignment->end_date?->toDateString();
        $assignment->forceFill(['end_date' => $endDate])->save();
        if ($endDate < ShiftSchedule::finishedBefore()) {
            ShiftSchedule::forgetFinishedDays(Carbon::parse($endDate)->addDay()->toDateString(), [$assignment->employee_id]);
        }

        Activity::record('attendance.shift_assignment_ended', "Shift assignment ended on {$endDate}", $assignment, ['changes' => ['end_date' => ['old' => $before, 'new' => $endDate]]]);

        return response()->json([...self::present($assignment->load(['shift', 'rotation'])), 'message' => "Ends on {$endDate}."]);
    }

    /**
     * Only an assignment that has not started yet can be deleted; one that has started is ended instead.
     */
    public function destroy(ShiftAssignment $assignment): JsonResponse
    {
        $this->ensureManageable($assignment);

        if ($assignment->start_date->toDateString() <= self::today()) {
            throw ValidationException::withMessages(['assignment' => 'This assignment has already started. End it instead, so past days keep their shift.']);
        }

        $assignment->delete();
        Activity::record('attendance.shift_assignment_removed', 'Shift assignment from '.$assignment->start_date->toDateString().' removed', $assignment, ['employee_id' => $assignment->employee_id]);

        return response()->json(['message' => 'Assignment removed.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, CurrentCompany $company): array
    {
        $inCompany = fn (string $table) => Rule::exists($table, 'id')->where('company_id', $company->id());

        $data = $request->validate([
            'employee_ids' => ['required', 'array', 'min:1', 'max:300'],
            'employee_ids.*' => ['required', 'distinct', $inCompany('employees')],
            'type' => ['required', Rule::in(['fixed', 'rotation'])],
            'work_shift_id' => ['required_if:type,fixed', 'nullable', $inCompany('work_shifts')->where('is_active', true)],
            'shift_rotation_id' => ['required_if:type,rotation', 'nullable', $inCompany('shift_rotations')],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'rotation_start_date' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'employee_ids.required' => 'Choose at least one employee.',
            'work_shift_id.required_if' => 'Choose the shift.',
            'work_shift_id.exists' => 'Choose one of the company’s active shifts.',
            'shift_rotation_id.required_if' => 'Choose the rotation.',
            'end_date.after_or_equal' => 'The end date must be on or after the start date.',
        ]);

        $outside = Employee::query()->whereIn('id', $data['employee_ids'])->get()->reject(fn (Employee $employee): bool => $this->canManage($employee));
        if ($outside->isNotEmpty()) {
            throw ValidationException::withMessages(['employee_ids' => 'You can only plan shifts for people you manage: '.$outside->map->fullName()->take(5)->implode(', ').'.']);
        }

        return $data;
    }

    /**
     * Per employee: manual assignments overlapping the period, and approved shift changes inside it.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, array<string, mixed>>
     */
    private function clashes(array $data): Collection
    {
        $start = $data['start_date'];
        $end = $data['end_date'] ?? null;
        $overlapping = fn ($query) => $query->where(fn ($inner) => $inner->whereNull('end_date')->orWhere('end_date', '>=', $start))
            ->when($end !== null, fn ($inner) => $inner->where('start_date', '<=', $end));

        $assignments = ShiftAssignment::query()->with(['shift', 'rotation'])->whereIn('employee_id', $data['employee_ids'])->where($overlapping)->orderBy('start_date')->get()->groupBy('employee_id');

        return Employee::query()->whereIn('id', $data['employee_ids'])->get()->map(function (Employee $employee) use ($assignments): array {
            $own = $assignments->get($employee->id, collect());

            return [
                'employee' => ['id' => $employee->id, 'full_name' => $employee->fullName()],
                'overlaps' => $own->where('source', ShiftAssignment::SOURCE_MANUAL)->map(fn (ShiftAssignment $assignment): array => self::present($assignment))->values()->all(),
                'kept_shift_changes' => $own->where('source', ShiftAssignment::SOURCE_REQUEST)->map(fn (ShiftAssignment $assignment): array => self::present($assignment))->values()->all(),
            ];
        });
    }

    /**
     * Ends, splits, trims or removes the employee's manual assignments so [start, end] is free.
     */
    private function makeRoom(string $employeeId, string $start, ?string $end): void
    {
        $dayBefore = Carbon::parse($start)->subDay()->toDateString();
        $dayAfter = $end !== null ? Carbon::parse($end)->addDay()->toDateString() : null;

        $overlaps = ShiftAssignment::query()->where('employee_id', $employeeId)->where('source', ShiftAssignment::SOURCE_MANUAL)
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', $start))
            ->when($end !== null, fn ($query) => $query->where('start_date', '<=', $end))
            ->get();

        foreach ($overlaps as $old) {
            $oldEnd = $old->end_date?->toDateString();
            $continuesAfter = $dayAfter !== null && ($oldEnd === null || $oldEnd > $end);

            if ($old->start_date->toDateString() < $start) {
                // Starts before: it ends the day before, and carries on after a temporary new one.
                if ($continuesAfter) {
                    ShiftAssignment::query()->create([...$old->only(['employee_id', 'work_shift_id', 'shift_rotation_id', 'source', 'created_by']),
                        'rotation_start_date' => $old->rotation_start_date?->toDateString() ?? ($old->shift_rotation_id ? $old->start_date->toDateString() : null),
                        'start_date' => $dayAfter, 'end_date' => $oldEnd]);
                }
                $old->forceFill([
                    'end_date' => $dayBefore,
                    'rotation_start_date' => $old->rotation_start_date?->toDateString() ?? ($old->shift_rotation_id ? $old->start_date->toDateString() : null),
                ])->save();
            } elseif ($continuesAfter) {
                // Starts inside and runs past the new one: it now starts the day after (its cycle stays in step).
                $old->forceFill([
                    'start_date' => $dayAfter,
                    'rotation_start_date' => $old->rotation_start_date?->toDateString() ?? ($old->shift_rotation_id ? $old->start_date->toDateString() : null),
                ])->save();
            } else {
                $old->delete();
            }
        }
    }

    /**
     * Removes approved shift changes inside the period (HR chose to), marking the requests withdrawn.
     */
    private function withdrawChanges(string $employeeId, string $start, ?string $end, string $userId): void
    {
        $changes = ShiftAssignment::query()->where('employee_id', $employeeId)->where('source', ShiftAssignment::SOURCE_REQUEST)
            ->where('end_date', '>=', $start)->when($end !== null, fn ($query) => $query->where('start_date', '<=', $end))->get();

        foreach ($changes as $assignment) {
            $assignment->delete();
            ShiftChangeRequest::query()->whereKey($assignment->shift_change_request_id)
                ->update(['status' => ShiftChangeRequest::STATUS_WITHDRAWN, 'withdrawn_at' => now(), 'withdrawn_by' => $userId]);
        }
    }

    /**
     * The current manual assignment per employee (today).
     *
     * @param  list<string>  $employeeIds
     * @return Collection<string, ShiftAssignment>
     */
    private function currentManual(array $employeeIds): Collection
    {
        $today = self::today();

        return ShiftAssignment::query()->with(['shift', 'rotation'])->whereIn('employee_id', $employeeIds)->where('source', ShiftAssignment::SOURCE_MANUAL)
            ->where('start_date', '<=', $today)
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', $today))
            ->orderByDesc('start_date')->orderByDesc('created_at')->get()->groupBy('employee_id')->map->first();
    }

    /**
     * @return Builder<Employee>
     */
    private function viewScope()
    {
        $query = Employee::query();
        if ($this->access->can('attendance.view')) {
            return $this->access->scopeFor('attendance.view')->apply($query);
        }

        return $this->access->scopeFor($this->access->can('attendance.manage') ? 'attendance.manage' : 'attendance.shifts.manage')->apply($query);
    }

    private function canManageAny(): bool
    {
        return $this->access->canAny('attendance.manage', 'attendance.shifts.manage');
    }

    private function canManage(Employee $employee): bool
    {
        return ($this->access->can('attendance.manage') && $this->access->scopeFor('attendance.manage')->covers($employee))
            || ($this->access->can('attendance.shifts.manage') && $this->access->scopeFor('attendance.shifts.manage')->covers($employee));
    }

    private function ensureManageable(ShiftAssignment $assignment): void
    {
        abort_unless($assignment->source === ShiftAssignment::SOURCE_MANUAL, 422, 'Approved shift changes are withdrawn from the request, not here.');
        abort_unless($this->canManage($assignment->employee), 403, 'You can only plan shifts for people you manage.');
    }

    /**
     * Today in the company's time zone (shift dates are local calendar dates).
     */
    private static function today(): string
    {
        return now(CompanySetting::current()?->timezone ?: 'UTC')->toDateString();
    }

    private function ensureRange(string $from, string $to): void
    {
        if (Carbon::parse($from)->diffInDays(Carbon::parse($to)) >= self::MAX_SCHEDULE_DAYS) {
            throw ValidationException::withMessages(['to' => 'Up to '.self::MAX_SCHEDULE_DAYS.' days at a time.']);
        }
    }

    /**
     * @param  array<string, mixed>|null  $shift
     * @return array<string, mixed>|null
     */
    private static function summary(?array $shift): ?array
    {
        return $shift === null ? null : collect($shift)->only(['id', 'name', 'start', 'end', 'local_start', 'local_end', 'color', 'source', 'off', 'rotation', 'working_minutes', 'follows_daylight_saving'])->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(ShiftAssignment $assignment): array
    {
        $today = self::today();

        return [
            'id' => $assignment->id,
            'employee_id' => $assignment->employee_id,
            'type' => $assignment->shift_rotation_id !== null ? 'rotation' : 'fixed',
            'source' => $assignment->source,
            'shift' => $assignment->shift ? ['id' => $assignment->shift->id, 'name' => $assignment->shift->name, 'color' => $assignment->shift->color] : null,
            'rotation' => $assignment->rotation ? ['id' => $assignment->rotation->id, 'name' => $assignment->rotation->name] : null,
            'rotation_start_date' => $assignment->rotation_start_date?->toDateString(),
            'start_date' => $assignment->start_date->toDateString(),
            'end_date' => $assignment->end_date?->toDateString(),
            'started' => $assignment->start_date->toDateString() <= $today,
        ];
    }
}
