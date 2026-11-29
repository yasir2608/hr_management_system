<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A named work shift (e.g. Morning 06:00–14:00). The default shift applies to everyone without an
 * assignment. Times and rules are versioned from a date (see WorkShiftVersion), so editing a shift
 * never changes how past days were judged.
 */
#[Fillable(['name', 'color', 'is_default', 'is_active'])]
class WorkShift extends Model
{
    use BelongsToCompany, HasUlids;

    /** The rules a shift's versions carry. */
    public const RULES = ['start_time', 'end_time', 'break_minutes', 'late_grace_minutes', 'early_leave_grace_minutes', 'follows_daylight_saving'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    /**
     * @return HasMany<WorkShiftVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(WorkShiftVersion::class);
    }

    /**
     * The version in force on a date: the latest starting on or before it, else the earliest.
     */
    public function versionOn(string $date): ?WorkShiftVersion
    {
        $versions = $this->relationLoaded('versions') ? $this->versions : $this->versions()->get();
        $sorted = $versions->sortBy(fn (WorkShiftVersion $version): string => $version->effective_from?->toDateString() ?? '0000-00-00')->values();

        return $sorted->filter(fn (WorkShiftVersion $version): bool => $version->effective_from === null || $version->effective_from->toDateString() <= $date)->last()
            ?? $sorted->first();
    }

    /**
     * A change of times or rules waiting to start after the given date, if any.
     */
    public function nextVersionAfter(string $date): ?WorkShiftVersion
    {
        $versions = $this->relationLoaded('versions') ? $this->versions : $this->versions()->get();

        return $versions->filter(fn (WorkShiftVersion $version): bool => $version->effective_from !== null && $version->effective_from->toDateString() > $date)
            ->sortBy(fn (WorkShiftVersion $version): string => $version->effective_from->toDateString())->first();
    }

    /**
     * Sets the times and rules from a date (NULL = since always). Versions starting later are
     * replaced: the newest edit decides from its date on.
     *
     * @param  array<string, mixed>  $rules
     */
    public function setRules(array $rules, ?string $from, ?string $userId = null): WorkShiftVersion
    {
        $base = $from === null ? null : $this->versionOn($from);
        $values = [...($base ? $base->only(self::RULES) : []), ...array_intersect_key($rules, array_flip(self::RULES))];

        $this->versions()->when($from !== null, fn ($query) => $query->where('effective_from', '>', $from))->when($from === null, fn ($query) => $query->whereNotNull('effective_from'))->delete();
        $version = $this->versions()->updateOrCreate(['effective_from' => $from], [...$values, 'created_by' => $userId]);
        $this->unsetRelation('versions');

        return $version;
    }

    /**
     * The shift as attendance reads it on a date.
     *
     * @return array{id: string, name: string, color: ?string, start: string, end: string, break_minutes: int, working_minutes: int, late_grace_minutes: int, early_leave_grace_minutes: int, follows_daylight_saving: bool, effective_from: ?string}|null
     */
    public function toShift(string $date): ?array
    {
        $version = $this->versionOn($date);

        return $version === null ? null : ['id' => $this->id, 'name' => $this->name, 'color' => $this->color, ...$version->rules()];
    }

    /**
     * When a shift starts and ends on a date, in the given time zone.
     *
     * A shift that follows daylight saving starts at its local clock time all year. One that does not
     * is fixed to the time zone's standard (winter) offset, so during daylight saving it starts an hour
     * later on the local clock.
     *
     * @param  array{start: string, end: string, follows_daylight_saving?: bool}  $shift
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function window(array $shift, string $date, string $timezone): array
    {
        $follows = $shift['follows_daylight_saving'] ?? true;
        $zone = $follows ? $timezone : self::standardOffset($timezone, $date);

        $start = Carbon::createFromFormat('Y-m-d H:i', "{$date} {$shift['start']}", $zone)->seconds(0);
        $end = Carbon::createFromFormat('Y-m-d H:i', "{$date} {$shift['end']}", $zone)->seconds(0);
        if ($end->lessThanOrEqualTo($start)) {
            $end->addDay();
        }

        return [$start->setTimezone($timezone), $end->setTimezone($timezone)];
    }

    /**
     * The shift with its real local start and end for the date (they differ from the set times only
     * for a shift that does not follow daylight saving, during daylight saving).
     *
     * @param  array<string, mixed>|null  $shift
     * @return array<string, mixed>|null
     */
    public static function withLocalTimes(?array $shift, string $date, string $timezone): ?array
    {
        if ($shift === null || ($shift['off'] ?? false)) {
            return $shift;
        }

        [$start, $end] = self::window($shift, $date, $timezone);

        return [...$shift, 'local_start' => $start->format('H:i'), 'local_end' => $end->format('H:i')];
    }

    /**
     * The time zone's standard offset in the date's year (the smaller of its January and July offsets), e.g. "+01:00".
     */
    private static function standardOffset(string $timezone, string $date): string
    {
        $year = substr($date, 0, 4);
        $minutes = min(
            Carbon::parse("{$year}-01-01 12:00", $timezone)->utcOffset(),
            Carbon::parse("{$year}-07-01 12:00", $timezone)->utcOffset(),
        );

        return sprintf('%s%02d:%02d', $minutes < 0 ? '-' : '+', intdiv(abs($minutes), 60), abs($minutes) % 60);
    }
}
