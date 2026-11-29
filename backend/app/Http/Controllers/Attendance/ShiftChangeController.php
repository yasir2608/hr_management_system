<?php

namespace App\Http\Controllers\Attendance;

use App\Access\Access;
use App\Attendance\ChangeRequests;
use App\Attendance\Clock;
use App\Attendance\ShiftSchedule;
use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\CompanyPreference;
use App\Models\ShiftChangeRequest;
use App\Models\WorkShift;
use App\Support\Activity;
use App\Tenancy\CurrentCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Requests to work another shift for some days, from the employee or their manager. Who approves
 * is the company's choice (Attendance settings); approved requests become a shift assignment.
 */
class ShiftChangeController extends Controller
{
    public const MAX_DAYS = 31;

    public function __construct(private readonly Access $access, private readonly ChangeRequests $requests, private readonly ShiftSchedule $schedule, private readonly Clock $clock) {}

    public function store(Request $request, CurrentCompany $company): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['nullable', 'string'],
            'work_shift_id' => ['required', Rule::exists('work_shifts', 'id')->where('company_id', $company->id())->where('is_active', true)],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'work_shift_id.required' => 'Choose the shift you want to work.',
            'work_shift_id.exists' => 'Choose one of the company’s shifts.',
            'start_date.after_or_equal' => 'Shift changes are for today or later.',
            'end_date.after_or_equal' => 'The last day must be on or after the first day.',
            'reason.required' => 'Say why you need the change; the approver will read it.',
        ]);

        $employee = $this->requests->targetEmployee($data['employee_id'] ?? null);
        $shift = WorkShift::query()->with('versions')->findOrFail($data['work_shift_id']);

        if (Carbon::parse($data['start_date'])->diffInDays(Carbon::parse($data['end_date'])) >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['end_date' => 'A shift change can cover up to '.self::MAX_DAYS.' days. For longer, ask HR to change the assignment.']);
        }

        // Today can only change before the person has clocked in for it.
        $localToday = now($this->clock->timezone($employee->loadMissing('location')))->toDateString();
        if ($data['start_date'] <= $localToday && AttendanceRecord::query()->where('employee_id', $employee->id)->where('work_date', $localToday)->exists()) {
            throw ValidationException::withMessages(['start_date' => "{$employee->fullName()} has already clocked in today. Start the change tomorrow."]);
        }

        $overlap = ShiftChangeRequest::query()->where('employee_id', $employee->id)->whereIn('status', ShiftChangeRequest::OPEN_STATUSES)
            ->where('start_date', '<=', $data['end_date'])->where('end_date', '>=', $data['start_date'])->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['start_date' => 'A shift change for some of these days is already waiting for a decision.']);
        }

        $current = collect($this->schedule->forEmployees(collect([$employee]), $data['start_date'], $data['end_date'])[$employee->id]);
        if ($current->every(fn (?array $day): bool => ($day['id'] ?? null) === $shift->id)) {
            throw ValidationException::withMessages(['work_shift_id' => "{$employee->fullName()} already works {$shift->name} on these days."]);
        }

        $currentNames = $current->map(fn (?array $day): string => $day['name'] ?? 'No shift')->unique()->implode(', ');
        $dates = $data['start_date'] === $data['end_date'] ? $data['start_date'] : "{$data['start_date']} to {$data['end_date']}";

        [$change, $message] = DB::transaction(function () use ($data, $employee, $shift, $request, $currentNames, $dates): array {
            $change = ShiftChangeRequest::query()->create([
                'employee_id' => $employee->id,
                'work_shift_id' => $shift->id,
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'reason' => $data['reason'],
                'status' => ShiftChangeRequest::STATUS_PENDING,
                'requested_by' => $request->user()->id,
            ]);

            Activity::record('attendance.shift_change_requested', "Shift change to {$shift->name} requested for {$employee->fullName()} ({$dates})", $change);

            $message = $this->requests->submit($change, 'shift_change', $request->user(), $employee, "Shift change for {$employee->fullName()}", [
                'dates' => $dates,
                'current_shift' => $currentNames,
                'requested_shift' => ($rules = $shift->toShift($data['start_date'])) ? "{$shift->name} ({$rules['start']}–{$rules['end']})" : $shift->name,
                'reason' => $data['reason'],
            ], CompanyPreference::current()->shiftChangeApproval());

            return [$change, $message];
        });

        return response()->json(['id' => $change->id, 'status' => $change->fresh()->status, 'message' => $message], 201);
    }

    /**
     * Requests made by or for the signed-in employee.
     */
    public function mine(Request $request): JsonResponse
    {
        $employee = $this->access->employee();
        $userId = $request->user()->id;

        $changes = ShiftChangeRequest::query()->with(['shift', 'employee', 'requester:id,name'])
            ->where(fn ($query) => $query->where('requested_by', $userId)->when($employee, fn ($inner) => $inner->orWhere('employee_id', $employee->id)))
            ->latest()->limit(50)->get();

        return response()->json(['data' => $changes->map(fn (ShiftChangeRequest $change): array => self::present($change))]);
    }

    /**
     * Requests of people within the viewer's attendance scope.
     */
    public function index(Request $request): JsonResponse
    {
        $status = $request->validate(['status' => ['nullable', 'string']])['status'] ?? 'pending,info_requested';

        $changes = $this->access->scopeFor('attendance.view')->applyByEmployee(ShiftChangeRequest::query())->with(['shift', 'employee', 'requester:id,name'])
            ->when($status !== 'all', fn ($query) => $query->whereIn('status', explode(',', $status)))
            ->latest()->limit(200)->get();

        return response()->json(['data' => $changes->map(fn (ShiftChangeRequest $change): array => self::present($change))]);
    }

    public function cancel(Request $request, ShiftChangeRequest $change): JsonResponse
    {
        $this->requests->cancel($change, $request->user());

        return response()->json(['message' => 'Request cancelled.']);
    }

    /**
     * Takes an approved change back for the days that have not started. The person, whoever asked,
     * their manager (attendance scope) or HR can do this.
     */
    public function withdraw(Request $request, ShiftChangeRequest $change): JsonResponse
    {
        $user = $request->user();
        $allowed = $change->requested_by === $user->id || $change->employee->user_id === $user->id
            || $this->access->can('attendance.manage') || $this->access->scopeFor('attendance.view')->covers($change->employee);
        abort_unless($allowed, 403, 'You cannot withdraw this shift change.');

        if ($change->status !== ShiftChangeRequest::STATUS_APPROVED) {
            throw ValidationException::withMessages(['status' => 'Only approved shift changes can be withdrawn. Cancel an open request instead.']);
        }

        if ($change->end_date->toDateString() <= now()->toDateString()) {
            throw ValidationException::withMessages(['status' => 'This shift change has already happened.']);
        }

        $change->withdraw($user);

        return response()->json(['message' => 'Shift change withdrawn. Days that had started keep it.']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(ShiftChangeRequest $change): array
    {
        return [
            'id' => $change->id,
            'employee' => ['id' => $change->employee->id, 'full_name' => $change->employee->fullName()],
            'shift' => $change->shift ? collect($change->shift->toShift($change->start_date->toDateString()))->only(['id', 'name', 'start', 'end', 'color'])->all() : null,
            'start_date' => $change->start_date->toDateString(),
            'end_date' => $change->end_date->toDateString(),
            'reason' => $change->reason,
            'status' => $change->status,
            'requested_by' => $change->requester?->name,
            'approval_request_id' => $change->approval_request_id,
            'created_at' => $change->created_at?->toIso8601String(),
            'decided_at' => $change->decided_at?->toIso8601String(),
            'withdrawn_at' => $change->withdrawn_at?->toIso8601String(),
            // Approved and not over yet: can still be taken back for the days that have not started.
            'can_withdraw' => $change->status === ShiftChangeRequest::STATUS_APPROVED && $change->end_date->toDateString() > now()->toDateString(),
        ];
    }
}
