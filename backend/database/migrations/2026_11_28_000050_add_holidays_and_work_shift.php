<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Public holidays and company days off. A holiday is not a working day: nobody is marked
     * absent on it and it does not count towards leave. location_id NULL = every location.
     *
     * company_preferences.attendance_started_on: the first day absences are counted, so
     * switching attendance on does not mark everyone absent for the months before.
     *
     * The company's work shift (local start and end time, NULL = not set) and the grace period
     * for a late clock-in: arriving within the grace minutes after the start is not late.
     */
    public function up(): void
    {
        Schema::create('company_holidays', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->foreignUlid('location_id')->nullable()->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('name', 120);
            $table->timestamps();

            $table->index(['company_id', 'date']);
        });

        Schema::table('company_preferences', function (Blueprint $table) {
            $table->date('attendance_started_on')->nullable()->after('attendance_enabled');
            $table->time('shift_start_time')->nullable()->after('standard_hours_per_day');
            $table->time('shift_end_time')->nullable()->after('shift_start_time');
            $table->unsignedSmallInteger('late_grace_minutes')->default(0)->after('shift_end_time');
        });

        // Companies already recording attendance start counting absences from today.
        DB::table('company_preferences')->where('attendance_enabled', true)->update(['attendance_started_on' => now()->toDateString()]);
    }

    public function down(): void
    {
        Schema::table('company_preferences', function (Blueprint $table) {
            $table->dropColumn(['attendance_started_on', 'shift_start_time', 'shift_end_time', 'late_grace_minutes']);
        });

        Schema::dropIfExists('company_holidays');
    }
};
