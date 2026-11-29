<?php

namespace App\Attendance;

use App\Access\Access;
use App\Approvals\ApprovalChain;
use App\Approvals\ApprovalEngine;
use App\Models\ApprovalRequest;
use App\Models\Employee;
use App\Models\ShiftChangeRequest;
use App\Models\User;
use App\Models\WorkingHoursChangeRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Shared steps for shift-change and working-hours-change requests.
 *
 * - People ask for themselves; a manager (anyone whose attendance scope covers the person) or
 *   HR (attendance.manage) can ask for someone else.
 * - The company's approval chain decides who approves; an empty chain approves straight away.
 */
class ChangeRequests
{
    public function __construct(private readonly Access $access, private readonly ApprovalEngine $approvals) {}

    /**
     * The person a request is for: the signed-in employee, or someone they may ask for.
     */
    public function targetEmployee(?string $employeeId): Employee
    {
        $self = $this->access->employee();

        if ($employeeId === null || $employeeId === $self?->id) {
            return $self?->load('manager.manager') ?? abort(404, 'Your account is not linked to an employee record.');
        }

        $employee = Employee::query()->with('manager.manager')->find($employeeId);

        if ($employee === null || ! ($this->access->can('attendance.manage') || $this->access->scopeFor('attendance.view')->covers($employee))) {
            throw ValidationException::withMessages(['employee_id' => 'You can only ask for yourself or for people you manage.']);
        }

        if ($employee->current_status === Employee::STATUS_ENDED) {
            throw ValidationException::withMessages(['employee_id' => "{$employee->fullName()} no longer works here."]);
        }

        return $employee;
    }

    /**
     * Sends the request through the company's chain, or approves it when the chain is empty.
     *
     * @param  ShiftChangeRequest|WorkingHoursChangeRequest  $subject
     * @param  list<string>  $chain  company chain (see ApprovalChain)
     * @param  array<string, mixed>  $summary
     * @return string a message for the requester
     */
    public function submit(Model $subject, string $type, User $requester, Employee $employee, string $title, array $summary, array $chain): string
    {
        if ($chain === []) {
            $approval = (new ApprovalRequest)->forceFill(['status' => ApprovalRequest::STATUS_APPROVED]);
            $subject->onApprovalDecided($approval);

            return 'Done. This change needs no approval and applies now.';
        }

        $request = $this->approvals->submit($subject, $type, $requester, $employee, $title, $summary, ApprovalChain::forEngine($chain, $employee));
        $subject->forceFill(['approval_request_id' => $request->id])->save();

        $first = $request->steps->first();
        $approver = $first?->approver_user_id ? User::query()->find($first->approver_user_id)?->name : null;

        return $approver !== null
            ? "Sent to {$approver} for approval."
            : 'Sent for approval.';
    }

    /**
     * The requester withdraws an open request.
     *
     * @param  ShiftChangeRequest|WorkingHoursChangeRequest  $subject
     */
    public function cancel(Model $subject, User $user): void
    {
        if (! $subject->isOpen()) {
            throw ValidationException::withMessages(['status' => 'Only open requests can be cancelled.']);
        }

        if ($subject->requested_by !== $user->id && $subject->employee->user_id !== $user->id) {
            abort(403, 'Only the person who asked, or the person it is for, can cancel this request.');
        }

        $approval = $subject->approval;
        if ($approval !== null) {
            $this->approvals->cancel($approval, $user);
        } else {
            $subject->forceFill(['status' => 'cancelled', 'decided_at' => now()])->save();
        }
    }
}
