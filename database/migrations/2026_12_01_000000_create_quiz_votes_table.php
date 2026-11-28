<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M4 (Voting): PRD §4 `quiz_votes`, one upvote per user and quiz. Plain foreign keys as
 * in the PRD: votes only exist on published quizzes, which can never be deleted (§5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quiz_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('quiz_id')->constrained();
            $table->timestamps();

            $table->unique(['user_id', 'quiz_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_votes');
    }
};
