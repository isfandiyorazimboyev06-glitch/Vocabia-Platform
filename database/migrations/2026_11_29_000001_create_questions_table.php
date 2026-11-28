<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M2 (Quizzes): PRD §4 `questions`.
 *
 * In a draft the prompt and options may still be empty and the correct option unset
 * (PRD §5: drafts may be incomplete). Publish validation requires them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('prompt', 200)->default('');
            $table->json('options');
            $table->unsignedTinyInteger('correct_option_index')->nullable();
            $table->timestamps();

            $table->index(['quiz_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questions');
    }
};
