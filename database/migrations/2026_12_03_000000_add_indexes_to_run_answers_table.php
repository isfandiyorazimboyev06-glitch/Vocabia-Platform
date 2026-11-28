<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M6 (Analytics review): PostgreSQL doesn't index foreign key columns by itself. Creator
 * analytics read run_answers by run (and group by question), run deletes cascade by
 * run, and question deletes check the plain question_id foreign key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('run_answers', function (Blueprint $table) {
            $table->index(['quiz_run_id', 'question_id']);
            $table->index('question_id');
        });
    }

    public function down(): void
    {
        Schema::table('run_answers', function (Blueprint $table) {
            $table->dropIndex(['quiz_run_id', 'question_id']);
            $table->dropIndex(['question_id']);
        });
    }
};
