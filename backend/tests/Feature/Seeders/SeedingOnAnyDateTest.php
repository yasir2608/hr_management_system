<?php

namespace Tests\Feature\Seeders;

use App\Models\Company;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The demo data is relative to the day it runs, so it must seed on any date. The year end is the hard case: "future"
 * leave requests fall in a new leave year whose monthly accrual has barely started (seeding failed on 12 December 2026).
 */
class SeedingOnAnyDateTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function yearEndDates(): array
    {
        return [
            'mid December' => ['2026-12-12 10:00:00'],
            'New Year’s Eve' => ['2026-12-31 10:00:00'],
            'first Monday of January' => ['2027-01-04 10:00:00'],
        ];
    }

    #[DataProvider('yearEndDates')]
    public function test_all_demo_companies_seed_around_the_year_end(string $date): void
    {
        $this->travelTo($date);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(12, Company::query()->count());
        $this->assertGreaterThan(100, DB::table('leave_requests')->count());
    }
}
