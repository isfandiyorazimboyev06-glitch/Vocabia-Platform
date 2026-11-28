<?php

namespace Database\Factories;

use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Enums\QuizMode;
use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Models\Question;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quiz>
 */
class QuizFactory extends Factory
{
    /**
     * A complete draft (publishable once it has 5–15 valid questions).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'mode' => QuizMode::Strict,
            'seconds_per_question' => 5,
        ];
    }

    /**
     * Adds valid questions (default 5, the minimum to publish).
     */
    public function withQuestions(int $count = 5): static
    {
        return $this->has(
            Question::factory()->count($count)->sequence(fn ($sequence) => ['position' => $sequence->index]),
            'questions',
        );
    }

    public function published(bool $listed = true): static
    {
        return $this->withQuestions()->state(fn () => [
            'status' => QuizStatus::Published,
            'is_listed' => $listed,
            'published_at' => now(),
        ]);
    }

    public function unpublished(): static
    {
        return $this->published()->state(fn () => ['status' => QuizStatus::Unpublished]);
    }

    public function casual(): static
    {
        return $this->state(fn () => ['mode' => QuizMode::Casual]);
    }
}
