<?php

namespace App\Company;

use App\Models\CompanyHoliday;
use App\Models\CompanySetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Which days are working days: the company's work days (Monday to Friday unless set
 * otherwise), less public holidays and company days off. A holiday can apply to every
 * location or to one location only.
 */
class WorkCalendar
{
    /**
     * @return list<int> ISO weekdays
     */
    public function workDays(): array
    {
        return array_map('intval', CompanySetting::current()?->work_days ?: [1, 2, 3, 4, 5]);
    }

    /**
     * Holidays in a range that apply to a location (or to everyone when no location is given), by date.
     *
     * @return Collection<string, string> date => holiday name
     */
    public function holidays(string $from, string $to, ?string $locationId = null): Collection
    {
        return CompanyHoliday::query()
            ->whereBetween('date', [$from, $to])
            ->where(fn ($query) => $query->whereNull('location_id')->when($locationId, fn ($inner) => $inner->orWhere('location_id', $locationId)))
            ->orderBy('date')
            ->get()
            ->mapWithKeys(fn (CompanyHoliday $holiday): array => [$holiday->date->toDateString() => $holiday->name]);
    }

    /**
     * @param  Collection<string, string>|null  $holidays  preloaded holidays for the range, by date
     */
    public function isWorkingDay(string $date, ?string $locationId = null, ?Collection $holidays = null): bool
    {
        if (! in_array(Carbon::parse($date)->isoWeekday(), $this->workDays(), true)) {
            return false;
        }

        $holidays ??= $this->holidays($date, $date, $locationId);

        return ! $holidays->has($date);
    }
}
