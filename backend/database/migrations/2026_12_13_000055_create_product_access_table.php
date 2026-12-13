<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which people in a company may use each Short product other than Short HR (every member uses Short HR, with
 * Short HR's own roles). Like role assignments, rows are never deleted: removing access sets revoked_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_access', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained();
            $table->foreignUlid('company_user_id')->constrained('company_users');
            $table->string('product', 20); // tickets | messages
            $table->foreignUlid('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignUlid('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'product', 'revoked_at']);
            $table->index(['company_user_id', 'product']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_access');
    }
};
