<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each Short product (HR, Ticketing, later Messaging) is subscribed separately, so plans and company subscriptions say
 * which product they are for. Everything recorded before this change was for Short HR.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_plans', function (Blueprint $table) {
            $table->string('product', 20)->default('hr')->after('id'); // hr | tickets | messages
            $table->index('product');
        });

        Schema::table('company_subscriptions', function (Blueprint $table) {
            $table->string('product', 20)->default('hr')->after('company_id');
            $table->index(['company_id', 'product', 'starts_on'], 'company_subscriptions_company_product_start_index');
        });

        DB::table('billing_plans')->update(['product' => 'hr']);
        DB::table('company_subscriptions')->update(['product' => 'hr']);
    }

    public function down(): void
    {
        Schema::table('company_subscriptions', function (Blueprint $table) {
            $table->dropIndex('company_subscriptions_company_product_start_index');
            $table->dropColumn('product');
        });

        Schema::table('billing_plans', function (Blueprint $table) {
            $table->dropIndex(['product']);
            $table->dropColumn('product');
        });
    }
};
