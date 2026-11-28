<?php

namespace App\Attendance;

use App\Models\AttendanceRecord;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A clock-in after the person already clocked out today. One shift per day: a mistaken
 * clock-out is fixed with a correction request, not with a second shift.
 */
class AlreadyClockedOut extends RuntimeException
{
    public function __construct(public readonly AttendanceRecord $closed)
    {
        parent::__construct('Already clocked out today.');
    }

    public function render(): JsonResponse
    {
        $at = $this->closed->localClockOut()?->format('H:i');

        return response()->json([
            'message' => "You already clocked out today at {$at}, so you cannot clock in again until tomorrow. If you clocked out by mistake, ask for a correction from My attendance.",
            'code' => 'ALREADY_CLOCKED_OUT',
            'shift' => ['id' => $this->closed->id, 'clock_out_local' => $this->closed->localClockOut()?->format('Y-m-d H:i')],
        ], 409);
    }
}
