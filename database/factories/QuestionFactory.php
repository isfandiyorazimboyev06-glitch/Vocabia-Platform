<?php

namespace Database\Factories;

use App\Modules\Quizzes\Models\Question;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Question>
 */
class QuestionFactory extends Factory
{
    /**
     * A valid question: non-empty prompt, 4 distinct options, a correct answer.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quiz_id' => Quiz::factory(),
            'position' => 0,
            'prompt' => 'What does "'.fake()->unique()->word().'" mean?',
            // Four distinct options (unique() guarantees no repeats).
            'options' => array_map(fn () => fake()->unique()->word(), range(1, 4)),
            'correct_option_index' => fake()->numberBetween(0, 3),
        ];
    }
}
