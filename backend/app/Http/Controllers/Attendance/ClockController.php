<?php

namespace App\Http\Controllers\Attendance;

use App\Access\Access;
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
        $timezone = $this->clock->timezone($employee);

        return response()->json([
            ...$this->clock->status($employee),
            'message' => 'Clocked in at '.$record->localClockIn()->format('H:i').' ('.$record->clock_in_timezone.').',
        ], 201);
    }

    public function out(Request $request): JsonResponse
    {
        $employee = $this->employee();
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $record = $this->clock->out($employee, $request, $data['note'] ?? null);
        $timezone = $this->clock->timezone($employee);
        $minutes = $record->minutes();

        return response()->json([
            ...$this->clock->status($employee),
            'message' => 'Clocked out at '.$record->localClockOut()->format('H:i').sprintf('. Shift: %dh %02dm.', intdiv($minutes, 60), $minutes % 60),
        ]);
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
