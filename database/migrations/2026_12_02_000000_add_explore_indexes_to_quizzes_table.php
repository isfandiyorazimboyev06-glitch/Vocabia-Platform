<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M5 (Discovery): indexes for Explore's three sorts over published, listed quizzes
 * (PRD §7: Popular = upvotes_count, Most played = runs_count, Newest = published_at).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->index(['status', 'is_listed', 'upvotes_count'], 'quizzes_explore_popular_index');
            $table->index(['status', 'is_listed', 'runs_count'], 'quizzes_explore_plays_index');
            $table->index(['status', 'is_listed', 'published_at'], 'quizzes_explore_newest_index');
        });
    }

    public function down(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropIndex('quizzes_explore_popular_index');
            $table->dropIndex('quizzes_explore_plays_index');
            $table->dropIndex('quizzes_explore_newest_index');
        });
    }
};
