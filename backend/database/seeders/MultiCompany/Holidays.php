<?php

namespace Database\Seeders\MultiCompany;

/**
 * Public holidays for 2026 and early 2027, as [date, name, location code or null for everyone].
 * Islamic holidays in Pakistan follow the expected moon-sighting dates.
 */
final class Holidays
{
    /**
     * @return list<array{0: string, 1: string, 2: ?string}>
     */
    public static function pakistan(?string $location = null): array
    {
        return self::at($location, [
            ['2026-02-05', 'Kashmir Solidarity Day'],
            ['2026-03-20', 'Eid ul-Fitr'],
            ['2026-03-21', 'Eid ul-Fitr holiday'],
            ['2026-03-23', 'Pakistan Day'],
            ['2026-05-01', 'Labour Day'],
            ['2026-05-27', 'Eid ul-Adha'],
            ['2026-05-28', 'Eid ul-Adha holiday'],
            ['2026-06-25', 'Ashura (9 Muharram)'],
            ['2026-06-26', 'Ashura (10 Muharram)'],
            ['2026-08-14', 'Independence Day'],
            ['2026-08-25', 'Eid Milad-un-Nabi'],
            ['2026-11-09', 'Iqbal Day'],
            ['2026-12-25', 'Quaid-e-Azam Day'],
            ['2027-02-05', 'Kashmir Solidarity Day'],
        ]);
    }

    /**
     * @return list<array{0: string, 1: string, 2: ?string}>
     */
    public static function england(?string $location = null): array
    {
        return self::at($location, [
            ['2026-01-01', 'New Year’s Day'],
            ['2026-04-03', 'Good Friday'],
            ['2026-04-06', 'Easter Monday'],
            ['2026-05-04', 'Early May bank holiday'],
            ['2026-05-25', 'Spring bank holiday'],
            ['2026-08-31', 'Summer bank holiday'],
            ['2026-12-25', 'Christmas Day'],
            ['2026-12-28', 'Boxing Day (substitute day)'],
            ['2027-01-01', 'New Year’s Day'],
        ]);
    }

    /**
     * @return list<array{0: string, 1: string, 2: ?string}>
     */
    public static function scotland(?string $location = null): array
    {
        return self::at($location, [
            ['2026-01-01', 'New Year’s Day'],
            ['2026-01-02', '2nd January'],
            ['2026-04-03', 'Good Friday'],
            ['2026-05-04', 'Early May bank holiday'],
            ['2026-05-25', 'Spring bank holiday'],
            ['2026-08-03', 'Summer bank holiday'],
            ['2026-11-30', 'St Andrew’s Day'],
            ['2026-12-25', 'Christmas Day'],
            ['2026-12-28', 'Boxing Day (substitute day)'],
            ['2027-01-01', 'New Year’s Day'],
        ]);
    }

    /**
     * @return list<array{0: string, 1: string, 2: ?string}>
     */
    public static function unitedStates(?string $location = null): array
    {
        return self::at($location, [
            ['2026-01-01', 'New Year’s Day'],
            ['2026-01-19', 'Martin Luther King Jr. Day'],
            ['2026-02-16', 'Presidents’ Day'],
            ['2026-05-25', 'Memorial Day'],
            ['2026-06-19', 'Juneteenth'],
            ['2026-07-03', 'Independence Day (observed)'],
            ['2026-09-07', 'Labor Day'],
            ['2026-11-26', 'Thanksgiving Day'],
            ['2026-11-27', 'Day after Thanksgiving'],
            ['2026-12-25', 'Christmas Day'],
            ['2027-01-01', 'New Year’s Day'],
        ]);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $days
     * @return list<array{0: string, 1: string, 2: ?string}>
     */
    private static function at(?string $location, array $days): array
    {
        return array_map(fn (array $day): array => [$day[0], $day[1], $location], $days);
    }
}
