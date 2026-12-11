<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    /** Tables the Northstar activity fills; a second run must not add to any of them. */
    private const ACTIVITY_TABLES = ['payroll_runs', 'payslips', 'bank_exports', 'contractors', 'contractor_invoices', 'leave_requests', 'attendance_records', 'attendance_corrections', 'company_holidays', 'employee_compensation_history', 'approval_requests'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-11 14:00:00'); // a Friday afternoon in London
    }

    public function test_the_demo_seeder_runs_twice_and_its_accounts_can_sign_in(): void
    {
        $this->seed(DemoSeeder::class);
        $counts = collect(self::ACTIVITY_TABLES)->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()]);

        $this->seed(DemoSeeder::class);

        $this->assertSame($counts->all(), collect(self::ACTIVITY_TABLES)->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()])->all());
        $this->postJson('/api/auth/login', ['email' => 'sarah@northstar.example', 'password' => DemoSeeder::PASSWORD])
            ->assertOk();
    }

    public function test_northstar_has_payroll_contractors_leave_and_recent_attendance(): void
    {
        $this->seed(DemoSeeder::class);
        $northstar = Company::query()->where('name', 'Northstar Studio')->firstOrFail();
        $rows = fn (string $table) => DB::table($table)->where('company_id', $northstar->id);

        // Payroll: three approved UK months with payslips and Bacs files, and this month's run calculated.
        $runs = $rows('payroll_runs')->orderBy('period_start')->get(['status', 'country_code', 'period_start']);
        $this->assertSame(['approved', 'approved', 'approved', 'calculated'], $runs->pluck('status')->all());
        $this->assertSame(['2026-09-01', '2026-10-01', '2026-11-01', '2026-12-01'], $runs->pluck('period_start')->all());
        $this->assertSame(['GB'], $runs->pluck('country_code')->unique()->values()->all());
        $this->assertGreaterThanOrEqual(12, $rows('payslips')->count());
        $this->assertSame(3, $rows('bank_exports')->count());

        $this->assertSame(3, $rows('contractors')->count());
        $this->assertSame(4, $rows('contractor_invoices')->count());

        // Attendance for the last 30 days, including today, and holidays.
        $this->assertTrue($rows('attendance_records')->where('work_date', '2026-12-11')->exists());
        $this->assertGreaterThan(60, $rows('attendance_records')->where('work_date', '>=', '2026-11-11')->count());
        $this->assertTrue($rows('company_holidays')->where('date', '2026-12-25')->exists());

        // The demo owner has requests waiting when she signs in.
        $sarah = User::query()->where('email', 'sarah@northstar.example')->firstOrFail();
        $inbox = $this->actingAs($sarah)->withHeader('X-Company-Id', $northstar->id)->getJson('/api/approvals?view=waiting')->assertOk();
        $this->assertGreaterThanOrEqual(2, count($inbox->json('data')));
    }
}
