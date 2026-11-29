<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A repeating pattern of shifts and days off, e.g. 7 days Early then 7 days Late, or 4 days Night
 * then 4 days off. The pattern is versioned from a date, so editing it never changes past days.
 */
#[Fillable(['name'])]
class ShiftRotation extends Model
{
    use BelongsToCompany, HasUlids;

    /** Marks a rotation day off in ShiftSchedule results. */
    public const OFF = 'off';

    /**
     * @return HasMany<ShiftRotationVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(ShiftRotationVersion::class);
    }

    /**
     * @return list<array{work_shift_id: ?string, days: int}>
     */
    public function patternOn(string $date): array
    {
        $versions = ($this->relationLoaded('versions') ? $this->versions : $this->versions()->get())
            ->sortBy(fn (ShiftRotationVersion $version): string => $version->effective_from?->toDateString() ?? '0000-00-00')->values();
        $version = $versions->filter(fn (ShiftRotationVersion $version): bool => $version->effective_from === null || $version->effective_from->toDateString() <= $date)->last()
            ?? $versions->first();

        return $version?->pattern ?? [];
    }

    /**
     * The current pattern (today).
     *
     * @return list<array{work_shift_id: ?string, days: int}>
     */
    public function pattern(): array
    {
        return $this->patternOn(now()->toDateString());
    }

    /**
     * Sets the pattern from a date (NULL = since always); later versions are replaced.
     *
     * @param  list<array{work_shift_id: ?string, days: int}>  $pattern
     */
    public function setPattern(array $pattern, ?string $from, ?string $userId = null): void
    {
        $this->versions()->when($from !== null, fn ($query) => $query->where('effective_from', '>', $from))->when($from === null, fn ($query) => $query->whereNotNull('effective_from'))->delete();
        $this->versions()->updateOrCreate(['effective_from' => $from], ['pattern' => $pattern, 'created_by' => $userId]);
        $this->unsetRelation('versions');
    }

    /**
     * @param  list<array{work_shift_id: ?string, days: int}>  $pattern
     */
    public static function cycleDays(array $pattern): int
    {
        return (int) collect($pattern)->sum('days');
    }

    /**
     * What the rotation gives on a date, counting the cycle from its start date: a shift id,
     * self::OFF for a day off, or null when the pattern is empty.
     */
    public function shiftIdOn(string $date, CarbonInterface|string $cycleStart): ?string
    {
        $pattern = $this->patternOn($date);
        $cycle = self::cycleDays($pattern);
        if ($cycle <= 0) {
            return null;
        }

        $offset = (int) Carbon::parse($cycleStart)->startOfDay()->diffInDays(Carbon::parse($date)->startOfDay(), false);
        $position = (($offset % $cycle) + $cycle) % $cycle;

        foreach ($pattern as $step) {
            if ($position < (int) $step['days']) {
                return $step['work_shift_id'] ?? self::OFF;
            }
            $position -= (int) $step['days'];
        }

        return null;
    }

    /**
     * Every shift the rotation has ever used.
     *
     * @return list<string>
     */
    public function shiftIds(): array
    {
        return ($this->relationLoaded('versions') ? $this->versions : $this->versions()->get())
            ->flatMap(fn (ShiftRotationVersion $version): array => collect($version->pattern)->pluck('work_shift_id')->filter()->all())
            ->unique()->values()->all();
    }
}
