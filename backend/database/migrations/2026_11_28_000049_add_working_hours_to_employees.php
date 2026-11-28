<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Daily working hours per employee (8 unless HR sets otherwise). Kept with the job history,
     * so a change is effective-dated and earlier values stay on record. Existing rows get 8.
     */
    public function up(): void
    {
        Schema::table('employee_job_history', function (Blueprint $table) {
            $table->decimal('working_hours_per_day', 4, 2)->default(8)->after('employment_type');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->decimal('current_working_hours_per_day', 4, 2)->default(8)->after('current_employment_type');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('current_working_hours_per_day');
        });

        Schema::table('employee_job_history', function (Blueprint $table) {
            $table->dropColumn('working_hours_per_day');
        });
    }
};
