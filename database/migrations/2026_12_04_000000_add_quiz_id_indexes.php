<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PostgreSQL doesn't index foreign keys by itself. Deleting a draft checks these tables
 * by quiz_id (foreign keys / cascades); without an index that is a full scan while the
 * quiz row is locked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quiz_user_stats', function (Blueprint $table) {
            $table->index('quiz_id');
        });

        Schema::table('quiz_votes', function (Blueprint $table) {
            $table->index('quiz_id');
        });
    }

    public function down(): void
    {
        Schema::table('quiz_user_stats', function (Blueprint $table) {
            $table->dropIndex(['quiz_id']);
        });

        Schema::table('quiz_votes', function (Blueprint $table) {
            $table->dropIndex(['quiz_id']);
        });
    }
};
