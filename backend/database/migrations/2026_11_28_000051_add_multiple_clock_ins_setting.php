<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether employees may clock in again after clocking out on the same day. Off by default:
     * one shift a day, and a mistaken clock-out is fixed with a correction request.
     */
    public function up(): void
    {
        Schema::table('company_preferences', function (Blueprint $table) {
            $table->boolean('allow_multiple_clock_ins')->default(false)->after('late_grace_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('company_preferences', function (Blueprint $table) {
            $table->dropColumn('allow_multiple_clock_ins');
        });
    }
};
