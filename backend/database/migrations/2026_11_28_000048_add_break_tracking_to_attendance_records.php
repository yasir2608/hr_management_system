<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table): void {
            $table->timestamp('break_started_at')->nullable()->after('clock_out_at');
            $table->unsignedInteger('break_seconds')->default(0)->after('break_started_at');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table): void {
            $table->dropColumn(['break_started_at', 'break_seconds']);
        });
    }
};
