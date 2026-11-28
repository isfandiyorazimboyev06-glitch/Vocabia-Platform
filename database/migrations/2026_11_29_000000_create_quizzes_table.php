<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M2 (Quizzes): PRD §4 `quizzes`.
 *
 * mode and seconds_per_question are nullable because a draft may be incomplete (PRD §5;
 * owner decision M2). Publishing requires them. Enums are strings backed by PHP enums
 * (portable to SQLite).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 80);
            $table->text('description')->nullable();
            $table->string('mode')->nullable();
            $table->unsignedTinyInteger('seconds_per_question')->nullable();
            $table->string('status')->default('draft');
            $table->boolean('is_listed')->default(true);
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('upvotes_count')->default(0);
            $table->unsignedInteger('runs_count')->default(0);
            $table->unsignedInteger('passes_count')->default(0);
            $table->unsignedInteger('reached_sum')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quizzes');
    }
};
