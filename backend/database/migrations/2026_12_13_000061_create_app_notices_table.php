<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Change notices for other Short apps (webhooks): where each app wants them and the key they are signed with, and a log
 * of every notice with its delivery attempts. Notices are written with the change itself and sent by a scheduled job,
 * which retries a failed delivery later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->string('notice_url', 2000)->nullable()->after('redirect_uris');
            $table->text('notice_secret')->nullable()->after('notice_url'); // encrypted
        });

        Schema::create('app_notices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->uuid('client_id');
            $table->string('product', 20);
            $table->string('event', 40);
            $table->ulid('company_id')->nullable()->index();
            $table->ulid('user_id')->nullable()->index(); // the person the notice is about
            $table->json('payload');
            $table->string('status', 20)->default('pending'); // pending | delivered | failed
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('next_attempt_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->unsignedSmallInteger('last_status')->nullable(); // HTTP status of the last attempt
            $table->string('last_error', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'next_attempt_at']);
            $table->index(['client_id', 'company_id', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_notices');

        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->dropColumn(['notice_url', 'notice_secret']);
        });
    }
};
