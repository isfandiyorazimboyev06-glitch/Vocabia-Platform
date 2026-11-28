<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PRD §4: run_answers.question_id is a plain foreign key (only quiz_run_id cascades).
 * The earlier cascade could silently delete analytics when a question was removed;
 * now such a delete fails loudly instead. Draft test runs are removed before their
 * questions (Gameplay, Q5), and deleting a whole draft still works: its runs and
 * answers cascade in the same statement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('run_answers', function (Blueprint $table) {
            $table->dropForeign(['question_id']);
            $table->foreign('question_id')->references('id')->on('questions');
        });
    }

    public function down(): void
    {
        Schema::table('run_answers', function (Blueprint $table) {
            $table->dropForeign(['question_id']);
            $table->foreign('question_id')->references('id')->on('questions')->cascadeOnDelete();
        });
    }
};
