<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** Tables this migration creates, newest first (the order they are dropped in). */
    private const TABLES = [
        'attendance_day_shifts', 'working_hours_change_requests', 'shift_assignments', 'shift_change_requests',
        'shift_rotation_versions', 'shift_rotations', 'work_shift_versions', 'work_shifts',
    ];

    /**
     * Named work shifts, rotations, shift assignments, shift-change and working-hours-change requests.
     *
     * - work_shifts: a company's shifts (e.g. Morning 06:00–14:00, Night 22:00–06:00). One may be the
     *   default: it applies to anyone without an assignment. An end not after the start runs past midnight.
     *   The times, grace periods, break and daylight-saving setting live in work_shift_versions, each
     *   from a date (effective_from NULL = since always), so editing a shift never changes past days.
     *   follows_daylight_saving: on = local clock times all year; off = the zone's standard time all year.
     * - shift_rotations / shift_rotation_versions: a repeating pattern, versioned the same way.
     *   pattern = [{"work_shift_id": "..." or null for days off, "days": 7}, ...]
     * - shift_assignments: a fixed shift or a rotation for an employee from start_date to end_date
     *   (NULL = open). Manual assignments never overlap (a new one replaces older ones); an approved
     *   shift change (source = request) takes priority on its own days.
     * - shift_change_requests: another shift for some days; approved ones become an assignment.
     * - working_hours_change_requests: new daily working hours from a date; approved ones become a job change.
     * - attendance_day_shifts: the shift a finished day was judged against, kept so history never changes.
     * - company_preferences.shift_change_approval / working_hours_change_approval: approval chains
     *   ("manager", "second_manager", "role:<key>", "user:<id>"); [] = no approval.
     * - approval_steps.approver_source: how a step's approver was chosen (manager, second_manager,
     *   role, user), so a manager change can move waiting manager steps.
     * - permission attendance.shifts.manage ("Manage shift schedules"), given to every role that
     *   already manages attendance.
     *
     * The company's single work shift (company_preferences.shift_start_time / shift_end_time /
     * late_grace_minutes) becomes the default shift "Standard shift", and those columns are dropped.
     */
    public function up(): void
    {
        // A first run on MySQL stopped part-way (index name too long) and left these tables empty.
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && DB::table($table)->count() === 0) {
                Schema::drop($table);
            }
        }

        Schema::create('work_shifts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->string('name', 80);
            $table->string('color', 7)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'name'], 'work_shifts_name_unique');
        });

        Schema::create('work_shift_versions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->foreignUlid('work_shift_id')->constrained()->cascadeOnDelete();
            $table->date('effective_from')->nullable();
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->unsignedSmallInteger('late_grace_minutes')->default(0);
            $table->unsignedSmallInteger('early_leave_grace_minutes')->default(0);
            $table->boolean('follows_daylight_saving')->default(true);
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['work_shift_id', 'effective_from'], 'wsv_shift_from_unique');
        });

        Schema::create('shift_rotations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->string('name', 80);
            $table->timestamps();

            $table->unique(['company_id', 'name'], 'shift_rotations_name_unique');
        });

        Schema::create('shift_rotation_versions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->foreignUlid('shift_rotation_id')->constrained()->cascadeOnDelete();
            $table->date('effective_from')->nullable();
            $table->json('pattern');
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['shift_rotation_id', 'effective_from'], 'srv_rotation_from_unique');
        });

        Schema::create('shift_change_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->foreignUlid('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('work_shift_id')->constrained();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('reason', 1000);
            $table->string('status', 20);
            $table->foreignUlid('approval_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('requested_by')->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->foreignUlid('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'employee_id', 'status'], 'scr_employee_status_idx');
        });

        Schema::create('shift_assignments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->foreignUlid('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('work_shift_id')->nullable()->constrained();
            $table->foreignUlid('shift_rotation_id')->nullable()->constrained();
            $table->date('rotation_start_date')->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('source', 20)->default('manual');
            $table->foreignUlid('shift_change_request_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'employee_id', 'start_date'], 'sa_employee_start_idx');
        });

        Schema::create('working_hours_change_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->foreignUlid('employee_id')->constrained()->cascadeOnDelete();
            $table->decimal('current_hours', 4, 2);
            $table->decimal('requested_hours', 4, 2);
            $table->date('effective_from');
            $table->date('applied_from')->nullable();
            $table->string('reason', 1000);
            $table->string('status', 20);
            $table->foreignUlid('approval_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('requested_by')->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'employee_id', 'status'], 'whcr_employee_status_idx');
        });

        Schema::create('attendance_day_shifts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->foreignUlid('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->json('shift')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'work_date'], 'ads_employee_date_unique');
        });

        Schema::table('company_preferences', function (Blueprint $table) {
            $table->json('shift_change_approval')->nullable()->after('allow_multiple_clock_ins');
            $table->json('working_hours_change_approval')->nullable()->after('shift_change_approval');
        });

        Schema::table('approval_steps', function (Blueprint $table) {
            $table->string('approver_source', 20)->nullable()->after('approver_role');
        });

        foreach (DB::table('company_preferences')->whereNotNull('shift_start_time')->whereNotNull('shift_end_time')->get() as $preferences) {
            $shiftId = (string) Str::ulid();
            DB::table('work_shifts')->insert([
                'id' => $shiftId, 'company_id' => $preferences->company_id, 'name' => 'Standard shift',
                'is_default' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('work_shift_versions')->insert([
                'id' => (string) Str::ulid(), 'company_id' => $preferences->company_id, 'work_shift_id' => $shiftId, 'effective_from' => null,
                'start_time' => $preferences->shift_start_time, 'end_time' => $preferences->shift_end_time,
                'late_grace_minutes' => $preferences->late_grace_minutes, 'follows_daylight_saving' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        Schema::table('company_preferences', function (Blueprint $table) {
            $table->dropColumn(['shift_start_time', 'shift_end_time', 'late_grace_minutes']);
        });

        $this->addShiftPermission();
    }

    public function down(): void
    {
        Schema::table('company_preferences', function (Blueprint $table) {
            $table->time('shift_start_time')->nullable()->after('standard_hours_per_day');
            $table->time('shift_end_time')->nullable()->after('shift_start_time');
            $table->unsignedSmallInteger('late_grace_minutes')->default(0)->after('shift_end_time');
        });

        // The default shift's current times go back on the company; everything else is removed.
        foreach (DB::table('work_shifts')->where('is_default', true)->get() as $shift) {
            $version = DB::table('work_shift_versions')->where('work_shift_id', $shift->id)
                ->where(fn ($query) => $query->whereNull('effective_from')->orWhere('effective_from', '<=', now()->toDateString()))
                ->orderByRaw('effective_from is null')->orderByDesc('effective_from')->first();
            if ($version !== null) {
                DB::table('company_preferences')->where('company_id', $shift->company_id)->update([
                    'shift_start_time' => $version->start_time, 'shift_end_time' => $version->end_time, 'late_grace_minutes' => $version->late_grace_minutes,
                ]);
            }
        }

        Schema::table('approval_steps', function (Blueprint $table) {
            $table->dropColumn('approver_source');
        });

        Schema::table('company_preferences', function (Blueprint $table) {
            $table->dropColumn(['shift_change_approval', 'working_hours_change_approval']);
        });

        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }

        $permission = DB::table('permissions')->where('key', 'attendance.shifts.manage')->value('id');
        if ($permission !== null) {
            DB::table('permission_role')->where('permission_id', $permission)->delete();
            DB::table('permissions')->where('id', $permission)->delete();
        }
    }

    /**
     * Adds "Manage shift schedules" and gives it to every role that already manages attendance.
     */
    private function addShiftPermission(): void
    {
        $manage = DB::table('permissions')->where('key', 'attendance.manage')->value('id');
        if ($manage === null) {
            return; // A fresh database: the catalogue is synced from config later.
        }

        $id = DB::table('permissions')->where('key', 'attendance.shifts.manage')->value('id');
        if ($id === null) {
            $id = (string) Str::ulid();
            DB::table('permissions')->insert([
                'id' => $id, 'key' => 'attendance.shifts.manage', 'group' => 'attendance', 'description' => 'Manage shift schedules',
                'is_sensitive' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        foreach (DB::table('permission_role')->where('permission_id', $manage)->get() as $grant) {
            DB::table('permission_role')->insertOrIgnore(['company_id' => $grant->company_id, 'role_id' => $grant->role_id, 'permission_id' => $id, 'created_at' => now()]);
        }
    }
};
