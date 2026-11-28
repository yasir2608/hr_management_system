<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\CompanyPreference;
use App\Support\Activity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The company's work shift and the grace period for late clock-ins. HR administrators and
 * owners (attendance.manage) set them; employees see them on the clock page.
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
            'shift_start_time' => ['nullable', 'date_format:H:i', 'required_with:shift_end_time'],
            'shift_end_time' => ['nullable', 'date_format:H:i', 'required_with:shift_start_time', 'different:shift_start_time'],
            'late_grace_minutes' => ['required', 'integer', 'between:0,240'],
            'allow_multiple_clock_ins' => ['sometimes', 'boolean'],
        ], [
            'shift_start_time.required_with' => 'Enter when the shift starts, or clear both times.',
            'shift_end_time.required_with' => 'Enter when the shift ends, or clear both times.',
            'shift_end_time.different' => 'The shift must end at a different time from when it starts.',
            'late_grace_minutes.between' => 'The grace period can be up to 240 minutes.',
        ], ['late_grace_minutes' => 'grace period']);

        $preferences = CompanyPreference::current();
        $preferences->fill([
            'shift_start_time' => $data['shift_start_time'] ?? null,
            'shift_end_time' => $data['shift_end_time'] ?? null,
            'late_grace_minutes' => (int) $data['late_grace_minutes'],
            'allow_multiple_clock_ins' => (bool) ($data['allow_multiple_clock_ins'] ?? $preferences->allow_multiple_clock_ins),
        ])->save();

        Activity::record('attendance.settings_updated', 'Attendance settings saved', $preferences, Activity::changes($preferences));

        return response()->json([...$this->present($preferences), 'message' => 'Attendance settings saved.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(CompanyPreference $preferences): array
    {
        $shift = $preferences->shift();

        return [
            'shift_start_time' => $shift['start'] ?? null,
            'shift_end_time' => $shift['end'] ?? null,
            'late_grace_minutes' => (int) ($preferences->late_grace_minutes ?? 0),
            'allow_multiple_clock_ins' => (bool) $preferences->allow_multiple_clock_ins,
            'standard_hours_per_day' => (float) $preferences->standard_hours_per_day,
        ];
    }
}
