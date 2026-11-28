<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M1 (Identity): reshape the starter kit's `users` table to PRD §4. Sign-in is Google
 * only, so password columns and the password-reset table go away.
 *
 * Runs on PostgreSQL and SQLite: `google_id` is added nullable first (SQLite can't add a
 * NOT NULL column without a default), then made required.
 *
 * Precondition: `users` is empty. Before M1 no user could sign in, so there are no real
 * accounts; existing rows can't be given a Google id and would make this fail.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('google_id')->nullable()->after('id');
            $table->string('avatar_url')->nullable()->after('email');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('google_id')->nullable(false)->change();
            $table->unique('google_id');
            $table->dropColumn(['email_verified_at', 'password']);
        });

        Schema::dropIfExists('password_reset_tokens');
    }

    public function down(): void
    {
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropColumn(['google_id', 'avatar_url']);
            $table->timestamp('email_verified_at')->nullable();
            // Nullable on rollback: passwords can't be restored for accounts created
            // through Google (the starter kit's column was NOT NULL).
            $table->string('password')->nullable();
        });
    }
};
