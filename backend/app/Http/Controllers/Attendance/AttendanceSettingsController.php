<?php

namespace App\Http\Controllers\Attendance;

use App\Approvals\ApprovalChain;
use App\Http\Controllers\Controller;
use App\Models\CompanyPreference;
use App\Support\Activity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Attendance settings HR administrators and owners (attendance.manage) set: more than one clock-in
 * a day, and who approves shift changes and working hours changes. Shifts themselves are managed
 * with WorkShiftController.
 */
class AttendanceSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json($this->present(CompanyPreference::current()));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'allow_multiple_clock_ins' => ['sometimes', 'boolean'],
            'shift_change_approval' => ['sometimes', 'present', 'array'],
            'working_hours_change_approval' => ['sometimes', 'present', 'array'],
        ]);

        $preferences = CompanyPreference::current();
        $preferences->fill([
            'allow_multiple_clock_ins' => (bool) ($data['allow_multiple_clock_ins'] ?? $preferences->allow_multiple_clock_ins),
        ]);

        foreach (['shift_change_approval', 'working_hours_change_approval'] as $field) {
            if ($request->exists($field)) {
                $preferences->{$field} = ApprovalChain::validated($request->input($field), $field);
            }
        }

        $preferences->save();

        Activity::record('attendance.settings_updated', 'Attendance settings saved', $preferences, Activity::changes($preferences));

        return response()->json([...$this->present($preferences), 'message' => 'Attendance settings saved.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(CompanyPreference $preferences): array
    {
        return [
            'allow_multiple_clock_ins' => (bool) $preferences->allow_multiple_clock_ins,
            'standard_hours_per_day' => (float) $preferences->standard_hours_per_day,
            'shift_change_approval' => $preferences->shiftChangeApproval(),
            'shift_change_approval_text' => ApprovalChain::describe($preferences->shiftChangeApproval()),
            'shift_change_approval_warnings' => ApprovalChain::warnings($preferences->shiftChangeApproval()),
            'working_hours_change_approval' => $preferences->workingHoursChangeApproval(),
            'working_hours_change_approval_text' => ApprovalChain::describe($preferences->workingHoursChangeApproval()),
            'working_hours_change_approval_warnings' => ApprovalChain::warnings($preferences->workingHoursChangeApproval()),
            'approval_presets' => ApprovalChain::PRESETS,
            'approval_options' => ApprovalChain::options(),
        ];
    }
}
