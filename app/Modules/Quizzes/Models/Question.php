<?php

namespace App\Modules\Quizzes\Models;

use Carbon\CarbonInterface;
use Database\Factories\QuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A question of a quiz (PRD §4): a plain-text prompt and exactly 4 options, one correct.
 *
 * @property int $id
 * @property int $quiz_id
 * @property int $position
 * @property string $prompt
 * @property list<string> $options
 * @property int|null $correct_option_index
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Quiz $quiz
 */
#[Fillable(['position', 'prompt', 'options', 'correct_option_index'])]
#[UseFactory(QuestionFactory::class)]
class Question extends Model
{
    /** @use HasFactory<QuestionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'options' => 'array',
            'correct_option_index' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Quiz, $this>
     */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }
}
