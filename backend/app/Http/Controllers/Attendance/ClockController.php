<?php

namespace App\Http\Controllers\Attendance;

use App\Access\Access;
use App\Attendance\AttendanceDays;
use App\Attendance\Clock;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClockController extends Controller
{
    public function __construct(private readonly Access $access, private readonly Clock $clock) {}

    public function show(): JsonResponse
    {
        return response()->json($this->clock->status($this->employee()));
    }

    public function in(Request $request): JsonResponse
    {
        $employee = $this->employee();
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $record = $this->clock->in($employee, $request, $data['note'] ?? null);
        $status = $this->clock->status($employee);
        $message = 'Clocked in at '.$record->localClockIn()->format('H:i').' ('.$record->clock_in_timezone.').';

        if ($status['today']['late_by_minutes'] > 0) {
            $message .= ' Marked late: '.self::duration($status['today']['late_by_minutes'])." after the {$status['shift']['local_start']} shift start.";
        }

        return response()->json([...$status, 'message' => $message], 201);
    }

    public function out(Request $request): JsonResponse
    {
        $employee = $this->employee();
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $record = $this->clock->out($employee, $request, $data['note'] ?? null);
        $minutes = $record->minutes();
        $status = $this->clock->status($employee);
        $message = 'Clocked out at '.$record->localClockOut()->format('H:i').'. Shift: '.self::duration($minutes).'.';

        if ($status['today']['status'] === AttendanceDays::SHORT) {
            $message .= ' Today is marked short: '.self::duration($status['today']['short_by_minutes']).' under your '.self::duration($status['today']['expected_minutes']).'.';
        }

        if ($status['multiple_clock_ins_allowed']) {
            $message .= ' Worked today so far: '.self::duration($status['minutes_today']).'. The day\'s total is settled after the day ends.';
        }

        if ($status['today']['left_early_by_minutes'] > 0) {
            $message .= " Marked as leaving early: the shift ends at {$status['shift']['local_end']}.";
        }

        return response()->json([...$status, 'message' => $message]);
    }

    private static function duration(int $minutes): string
    {
        return sprintf('%dh %02dm', intdiv($minutes, 60), $minutes % 60);
    }

    public function breakStart(): JsonResponse
    {
        $employee = $this->employee();
        $this->clock->startBreak($employee);

        return response()->json([...$this->clock->status($employee), 'message' => 'Break started.']);
    }

    public function breakEnd(): JsonResponse
    {
        $employee = $this->employee();
        $this->clock->endBreak($employee);

        return response()->json([...$this->clock->status($employee), 'message' => 'Break ended.']);
    }

    private function employee(): Employee
    {
        return $this->access->employee()?->load('location') ?? abort(404, 'Your account is not linked to an employee record.');
    }
}
