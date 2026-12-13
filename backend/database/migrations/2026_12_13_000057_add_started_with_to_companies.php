<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Short product a company first signed up for. Every company until now started with Short HR. A company that
 * started with Short HR keeps it until a Short HR agreement is recorded, even if it adds another product first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('started_with', 20)->default('hr')->after('status'); // hr | tickets | messages
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('started_with');
        });
    }
};
