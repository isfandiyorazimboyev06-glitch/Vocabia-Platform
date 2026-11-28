<?php

namespace App\Modules\Gameplay\Models;

use App\Modules\Gameplay\Enums\FailureReason;
use App\Modules\Quizzes\Models\Question;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One answer in a run, for analytics (PRD §4 run_answers). chosen_option_index is the
 * ORIGINAL option index (null for timeout / focus_lost). time_ms is server-measured in
 * strict mode and client-reported in casual mode.
 *
 * @property int $id
 * @property string $quiz_run_id
 * @property int $question_id
 * @property int|null $chosen_option_index
 * @property bool $is_correct
 * @property FailureReason|null $failure_reason
 * @property int $time_ms
 * @property CarbonInterface|null $created_at
 * @property-read QuizRun $run
 * @property-read Question $question
 */
class RunAnswer extends Model
{
    public const UPDATED_AT = null;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    /** Set by Gameplay Actions only; listed explicitly (no blanket unguarding). */
    protected $fillable = ['question_id', 'chosen_option_index', 'is_correct', 'failure_reason', 'time_ms'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'chosen_option_index' => 'integer',
            'is_correct' => 'boolean',
            'failure_reason' => FailureReason::class,
            'time_ms' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<QuizRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(QuizRun::class, 'quiz_run_id');
    }

    /**
     * @return BelongsTo<Question, $this>
     */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
