<?php

namespace Tests\Feature\Seeders;

use App\Models\Company;
use App\Models\Employee;
use Database\Seeders\MultiCompanySeeder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The ten demo companies seed cleanly and every connection holds: foreign keys point at rows of
 * the same company, reporting lines form one tree per company, history matches the current
 * columns, logins line up with memberships and roles, and each kind of request appears at every
 * status.
 */
class MultiCompanySeederTest extends TestCase
{
    use RefreshDatabase;

    /** History tables and the employee columns their row in force today must match. */
    private const HISTORY = [
        'employee_job_history' => ['job_title' => 'current_job_title', 'department_id' => 'current_department_id', 'team_id' => 'current_team_id', 'employment_type' => 'current_employment_type', 'working_hours_per_day' => 'current_working_hours_per_day'],
        'employee_manager_history' => ['manager_employee_id' => 'current_manager_id'],
        'employee_location_history' => ['location_id' => 'current_location_id', 'work_arrangement' => 'current_work_arrangement'],
        'employee_status_history' => ['status' => 'current_status'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-30 10:00:00'); // a Monday: 15:00 in Karachi, 10:00 in London, 05:00 in New York
    }

    public function test_it_seeds_ten_connected_companies(): void
    {
        $this->seed(MultiCompanySeeder::class);

        $companies = Company::query()->whereIn('name', collect(MultiCompanySeeder::COMPANIES)->map(fn (string $class): string => $class::definition()['name']))->get();
        $this->assertCount(10, $companies);

        foreach ($companies as $company) {
            $this->assertManagerTree($company);
            $this->assertHistoryMatchesCurrent($company);
            $this->assertAccessLinesUp($company);
        }

        $this->assertNoBrokenForeignKeys();
        $this->assertSubjectsExist();
        $this->assertEveryStatusAppears();
        $this->assertAttendanceTimeZones();
    }

    public function test_running_it_again_adds_nothing(): void
    {
        $this->seed(MultiCompanySeeder::class);
        $employees = DB::table('employees')->count();

        $this->seed(MultiCompanySeeder::class);

        $this->assertSame($employees, DB::table('employees')->count());
    }

    private function assertManagerTree(Company $company): void
    {
        $employees = DB::table('employees')->where('company_id', $company->id)->get()->keyBy('id');
        $current = $employees->where('current_status', '!=', Employee::STATUS_ENDED);

        $tops = $current->whereNull('current_manager_id');
        $this->assertCount(1, $tops, "{$company->name} must have exactly one person at the top, found: ".$tops->pluck('employee_number')->implode(', '));

        foreach ($current as $employee) {
            $seen = [];
            for ($at = $employee; $at->current_manager_id !== null; $at = $employees[$at->current_manager_id]) {
                $this->assertArrayHasKey($at->current_manager_id, $employees->all(), "{$company->name}: {$at->employee_number} reports to someone outside the company.");
                $this->assertNotContains($at->id, $seen, "{$company->name}: reporting line of {$employee->employee_number} goes round in a loop.");
                $seen[] = $at->id;
                $this->assertNotSame(Employee::STATUS_ENDED, $employees[$at->current_manager_id]->current_status, "{$company->name}: {$at->employee_number} reports to someone who has left.");
            }
        }
    }

    private function assertHistoryMatchesCurrent(Company $company): void
    {
        $today = now()->toDateString();

        foreach (DB::table('employees')->where('company_id', $company->id)->get() as $employee) {
            foreach (self::HISTORY as $table => $columns) {
                $rows = DB::table($table)->where('employee_id', $employee->id)->orderBy('valid_from')->get();
                $this->assertLessThanOrEqual(1, $rows->whereNull('valid_to')->count(), "{$company->name}: {$employee->employee_number} has two open rows in {$table}.");
                $this->assertContiguous($rows, "{$company->name}: {$employee->employee_number} {$table}");

                $inForce = $rows->first(fn ($row): bool => $row->valid_from <= $today && ($row->valid_to === null || $row->valid_to > $today));
                foreach ($columns as $historyColumn => $employeeColumn) {
                    $expected = $inForce?->{$historyColumn};
                    $actual = $employee->{$employeeColumn};
                    if ($historyColumn === 'working_hours_per_day') {
                        $this->assertEqualsWithDelta((float) ($expected ?? 8), (float) $actual, 0.001, "{$company->name}: {$employee->employee_number} {$employeeColumn}");
                    } else {
                        $this->assertSame($expected, $actual, "{$company->name}: {$employee->employee_number} {$employeeColumn} does not match {$table}.");
                    }
                }
            }

            $pay = DB::table('employee_compensation_history')->where('employee_id', $employee->id)->orderBy('valid_from')->get();
            $this->assertLessThanOrEqual(1, $pay->whereNull('valid_to')->count());
            $this->assertContiguous($pay, "{$company->name}: {$employee->employee_number} pay");

            if ($employee->current_status === Employee::STATUS_ENDED) {
                $this->assertNotNull($employee->end_date, "{$company->name}: {$employee->employee_number} left but has no end date.");
            }
        }
    }

    /**
     * @param  Collection<int, object>  $rows  ordered by valid_from
     */
    private function assertContiguous(Collection $rows, string $label): void
    {
        $rows->values()->each(function ($row, int $index) use ($rows, $label): void {
            $next = $rows->values()->get($index + 1);
            if ($next !== null) {
                $this->assertSame($next->valid_from, $row->valid_to, "{$label}: history has a gap or overlap.");
            }
        });
    }

    private function assertAccessLinesUp(Company $company): void
    {
        $memberships = DB::table('company_users')->where('company_id', $company->id)->get()->keyBy('user_id');
        $active = fn (string $membershipId) => DB::table('role_assignments')->where('company_user_id', $membershipId)->whereNull('revoked_at');

        foreach (DB::table('employees')->where('company_id', $company->id)->whereNotNull('user_id')->get() as $employee) {
            $membership = $memberships->get($employee->user_id);
            $this->assertNotNull($membership, "{$company->name}: {$employee->employee_number} has a login but no membership.");

            if ($employee->current_status === Employee::STATUS_ENDED) {
                $this->assertSame('removed', $membership->status, "{$company->name}: {$employee->employee_number} left but can still sign in.");
                $this->assertSame(0, $active($membership->id)->count());
            }
        }

        foreach ($memberships->where('status', 'active') as $membership) {
            $this->assertGreaterThan(0, $active($membership->id)->count(), "{$company->name}: an active member has no role.");
        }

        $assignments = DB::table('role_assignments')->join('roles', 'roles.id', '=', 'role_assignments.role_id')
            ->where('role_assignments.company_id', $company->id)->select('role_assignments.*', 'roles.company_id as role_company')->get();
        foreach ($assignments as $assignment) {
            $this->assertSame($company->id, $assignment->role_company);
            $table = ['team' => 'teams', 'location' => 'locations', 'reporting_line' => 'employees'][$assignment->scope_type] ?? null;
            if ($table !== null) {
                $this->assertTrue(DB::table($table)->where('id', $assignment->scope_id)->where('company_id', $company->id)->exists(), "{$company->name}: a {$assignment->scope_type} scope points outside the company.");
            }
        }
    }

    /**
     * Every foreign key of every table points at an existing row, and a row of the same company
     * when both tables belong to companies.
     */
    private function assertNoBrokenForeignKeys(): void
    {
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            foreach (Schema::getForeignKeys($table) as $key) {
                [$column] = $key['columns'];
                [$target] = $key['foreign_columns'];
                $foreign = $key['foreign_table'];

                $missing = DB::table("{$table} as child")->whereNotNull("child.{$column}")
                    ->whereNotExists(fn ($query) => $query->from("{$foreign} as parent")->whereColumn("parent.{$target}", "child.{$column}"))->count();
                $this->assertSame(0, $missing, "{$table}.{$column} has {$missing} row(s) pointing at no {$foreign} row.");

                if ($column !== 'company_id' && Schema::hasColumn($table, 'company_id') && Schema::hasColumn($foreign, 'company_id') && $table !== 'activity_log') {
                    $crossing = DB::table("{$table} as child")->join("{$foreign} as parent", "parent.{$target}", '=', "child.{$column}")
                        ->whereColumn('parent.company_id', '!=', 'child.company_id')->count();
                    $this->assertSame(0, $crossing, "{$table}.{$column} has {$crossing} row(s) pointing at another company's {$foreign}.");
                }
            }
        }
    }

    private function assertSubjectsExist(): void
    {
        foreach (DB::table('approval_requests')->get() as $request) {
            $class = Relation::getMorphedModel($request->subject_type) ?? $request->subject_type;
            $table = (new $class)->getTable();
            $this->assertTrue(DB::table($table)->where('id', $request->subject_id)->where('company_id', $request->company_id)->exists(), "Approval “{$request->title}” has no subject.");
        }

        foreach (['leave_requests', 'attendance_corrections', 'shift_change_requests', 'working_hours_change_requests'] as $table) {
            $mismatched = DB::table("{$table} as subject")->join('approval_requests as approval', 'approval.id', '=', 'subject.approval_request_id')
                ->whereColumn('approval.status', '!=', 'subject.status')->count();
            $this->assertSame(0, $mismatched, "{$table} status differs from its approval request.");
        }
    }

    private function assertEveryStatusAppears(): void
    {
        $expect = [
            ['approval_requests', 'status', ['pending', 'info_requested', 'approved', 'declined', 'cancelled']],
            ['leave_requests', 'status', ['pending', 'info_requested', 'approved', 'declined', 'cancelled']],
            ['attendance_corrections', 'status', ['pending', 'info_requested', 'approved', 'declined']],
            ['shift_change_requests', 'status', ['pending', 'approved', 'declined']],
            ['working_hours_change_requests', 'status', ['pending', 'approved', 'declined']],
            ['employees', 'current_status', ['onboarding', 'active', 'on_leave', 'ended']],
            ['contractor_invoices', 'status', ['draft', 'received', 'pending_review', 'approved', 'rejected', 'paid']],
            ['contractor_contracts', 'status', ['draft', 'active', 'ended', 'terminated']],
            ['payroll_runs', 'status', ['draft', 'calculated', 'in_review', 'approved']],
            ['company_users', 'status', ['active', 'suspended', 'removed']],
            ['onboarding_tasks', 'status', ['todo', 'done', 'blocked']],
            ['invitations', 'status', ['pending', 'expired', 'revoked']],
        ];

        foreach ($expect as [$table, $column, $statuses]) {
            $found = DB::table($table)->distinct()->pluck($column)->all();
            foreach ($statuses as $status) {
                $this->assertContains($status, $found, "No {$table} row is {$status}.");
            }
        }

        $this->assertGreaterThan(0, DB::table('payslips')->count());
        $this->assertGreaterThan(0, DB::table('bank_exports')->count());
        $this->assertGreaterThan(0, DB::table('user_notifications')->whereNull('read_at')->count());
        $this->assertGreaterThan(0, DB::table('shift_assignments')->whereNotNull('shift_rotation_id')->count());
        $this->assertGreaterThan(0, DB::table('roles')->where('is_system', false)->count());
    }

    /**
     * Clock-ins carry the offset of their own moment: London changes with daylight saving, Karachi never does.
     */
    private function assertAttendanceTimeZones(): void
    {
        $offsets = fn (string $zone) => DB::table('attendance_records')->where('clock_in_timezone', $zone)->distinct()->pluck('clock_in_utc_offset')->sort()->values()->all();

        $this->assertSame([300], $offsets('Asia/Karachi'));
        $this->assertSame([0, 60], $offsets('Europe/London'));
        $this->assertSame([-420], $offsets('America/Phoenix'));
        $this->assertNotEmpty(DB::table('attendance_records')->whereNull('clock_out_at')->get());
    }
}
