<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the retention job removed a former employee's HR data and, later, their payroll data
     * (after which the record is anonymised). See config/retention.php.
     */
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->timestamp('hr_data_purged_at')->nullable()->after('end_date');
            $table->timestamp('payroll_data_purged_at')->nullable()->after('hr_data_purged_at');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['hr_data_purged_at', 'payroll_data_purged_at']);
        });
    }
};
