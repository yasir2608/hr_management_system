<?php

namespace App\Leave;

use App\Company\WorkCalendar;
use Carbon\CarbonPeriod;

/**
 * Counts the working days a leave request covers: the company's working days, less public
 * holidays for the employee's location.
 */
class WorkingDays
{
    public function __construct(private readonly WorkCalendar $calendar) {}

    public function count(string $start, string $end, bool $startHalf = false, bool $endHalf = false, ?string $locationId = null): float
    {
        $holidays = $this->calendar->holidays($start, $end, $locationId);
        $isWorkDay = fn (string $date): bool => $this->calendar->isWorkingDay($date, $locationId, $holidays);
        $days = 0.0;

        foreach (CarbonPeriod::create($start, $end) as $day) {
            if ($isWorkDay($day->toDateString())) {
                $days += 1;
            }
        }

        if ($days > 0 && $startHalf && $isWorkDay($start)) {
            $days -= 0.5;
        }

        if ($days > 0 && $endHalf && $isWorkDay($end) && ! ($start === $end && $startHalf)) {
            $days -= 0.5;
        }

        return max($days, 0.0);
    }
}
