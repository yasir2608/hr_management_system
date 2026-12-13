<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A discount agreed on one product's agreement, as a percentage of its price: for example the bundle discount a
 * company gets for taking more than one Short product. Empty means no discount.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_subscriptions', function (Blueprint $table) {
            $table->decimal('discount_percent', 5, 2)->nullable()->after('price');
        });
    }

    public function down(): void
    {
        Schema::table('company_subscriptions', function (Blueprint $table) {
            $table->dropColumn('discount_percent');
        });
    }
};
