<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M3a (Gameplay): PRD §4 `quiz_runs` and `run_answers`, plus Q1 `is_test_run`.
 *
 * Timestamps use millisecond precision: strict timing is decided by the server's clock
 * (PRD §6, `current_issued_at`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quiz_runs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            // Exactly one of user_id / guest_token is set (PRD §4).
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('guest_token', 40)->nullable()->index();
            $table->string('mode');
            $table->boolean('is_test_run')->default(false);
            $table->json('question_order');
            $table->json('option_orders')->nullable();
            $table->string('salt')->nullable();
            $table->unsignedSmallInteger('current_index')->default(0);
            $table->timestamp('current_issued_at', precision: 3)->nullable();
            $table->string('status');
            $table->string('failure_reason')->nullable();
            $table->unsignedSmallInteger('reached')->default(0);
            $table->timestamp('started_at', precision: 3);
            $table->timestamp('finished_at', precision: 3)->nullable();

            $table->index(['quiz_id', 'status']);
            $table->index(['user_id', 'quiz_id']);
        });

        Schema::create('run_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('quiz_run_id')->constrained('quiz_runs')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('chosen_option_index')->nullable();
            $table->boolean('is_correct');
            $table->string('failure_reason')->nullable();
            $table->unsignedInteger('time_ms');
            $table->timestamp('created_at', precision: 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('run_answers');
        Schema::dropIfExists('quiz_runs');
    }
};
