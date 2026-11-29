<?php

namespace App\Http\Controllers\Attendance;

use App\Access\Access;
use App\Attendance\ChangeRequests;
use App\Employees\EmployeeRules;
use App\Http\Controllers\Controller;
use App\Models\CompanyPreference;
use App\Models\WorkingHoursChangeRequest;
use App\Support\Activity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Requests to change an employee's daily working hours from a date, from the employee or their
 * manager. Who approves is the company's choice; approved requests become a job change.
 */
class WorkingHoursChangeController extends Controller
{
    public function __construct(private readonly Access $access, private readonly ChangeRequests $requests) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['nullable', 'string'],
            'working_hours_per_day' => array_values(array_filter([...EmployeeRules::workingHours(), 'required'], fn ($rule): bool => $rule !== 'nullable')),
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'working_hours_per_day.required' => 'Enter the hours per day you want to work.',
            'effective_from.after_or_equal' => 'A change of hours starts today or later.',
            'reason.required' => 'Say why you need the change; the approver will read it.',
        ], ['working_hours_per_day' => 'working hours per day']);

        $employee = $this->requests->targetEmployee($data['employee_id'] ?? null);
        $current = $employee->workingHoursPerDay();
        $requested = round((float) $data['working_hours_per_day'], 2);

        if (abs($requested - $current) < 0.001) {
            throw ValidationException::withMessages(['working_hours_per_day' => "{$employee->fullName()} already works {$current} hours a day."]);
        }

        if (WorkingHoursChangeRequest::query()->where('employee_id', $employee->id)->whereIn('status', WorkingHoursChangeRequest::OPEN_STATUSES)->exists()) {
            throw ValidationException::withMessages(['working_hours_per_day' => 'A working hours change is already waiting for a decision.']);
        }

        [$change, $message] = DB::transaction(function () use ($data, $employee, $current, $requested, $request): array {
            $change = WorkingHoursChangeRequest::query()->create([
                'employee_id' => $employee->id,
                'current_hours' => $current,
                'requested_hours' => $requested,
                'effective_from' => $data['effective_from'],
                'reason' => $data['reason'],
                'status' => WorkingHoursChangeRequest::STATUS_PENDING,
                'requested_by' => $request->user()->id,
            ]);

            Activity::record('employee.working_hours_change_requested', "Working hours change to {$requested} h/day requested for {$employee->fullName()} from {$data['effective_from']}", $change);

            $message = $this->requests->submit($change, 'working_hours_change', $request->user(), $employee, "Working hours change for {$employee->fullName()}", [
                'current_hours' => "{$current} hours a day",
                'requested_hours' => "{$requested} hours a day",
                'from' => $data['effective_from'],
                'reason' => $data['reason'],
                'note' => 'Daily hours do not change pay by themselves. Check the pay record if pay depends on hours.',
            ], CompanyPreference::current()->workingHoursChangeApproval());

            return [$change, $message];
        });

        return response()->json(['id' => $change->id, 'status' => $change->fresh()->status, 'message' => $message], 201);
    }

    public function mine(Request $request): JsonResponse
    {
        $employee = $this->access->employee();
        $userId = $request->user()->id;

        $changes = WorkingHoursChangeRequest::query()->with(['employee', 'requester:id,name'])
            ->where(fn ($query) => $query->where('requested_by', $userId)->when($employee, fn ($inner) => $inner->orWhere('employee_id', $employee->id)))
            ->latest()->limit(50)->get();

        return response()->json(['data' => $changes->map(fn (WorkingHoursChangeRequest $change): array => self::present($change))]);
    }

    public function cancel(Request $request, WorkingHoursChangeRequest $change): JsonResponse
    {
        $this->requests->cancel($change, $request->user());

        return response()->json(['message' => 'Request cancelled.']);
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(WorkingHoursChangeRequest $change): array
    {
        return [
            'id' => $change->id,
            'employee' => ['id' => $change->employee->id, 'full_name' => $change->employee->fullName()],
            'current_hours' => (float) $change->current_hours,
            'requested_hours' => (float) $change->requested_hours,
            'effective_from' => $change->effective_from->toDateString(),
            // Approved after the requested date: the day it really started.
            'applied_from' => $change->applied_from?->toDateString(),
            'reason' => $change->reason,
            'status' => $change->status,
            'requested_by' => $change->requester?->name,
            'created_at' => $change->created_at?->toIso8601String(),
            'decided_at' => $change->decided_at?->toIso8601String(),
        ];
    }
}
