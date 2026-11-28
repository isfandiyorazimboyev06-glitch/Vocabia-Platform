<?php

namespace App\Modules\Progress\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Models\Quiz;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A signed-in user's record on one quiz (PRD §4 quiz_user_stats). Written only by the
 * Progress RecordRunResult Action (end-of-run bookkeeping, PRD §6).
 *
 * @property int $id
 * @property int $user_id
 * @property int $quiz_id
 * @property int $attempts
 * @property int $best_reached
 * @property bool $passed
 * @property CarbonInterface|null $first_passed_at
 * @property CarbonInterface $last_played_at
 * @property-read User $user
 * @property-read Quiz $quiz
 */
class QuizUserStat extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'best_reached' => 'integer',
            'passed' => 'boolean',
            'first_passed_at' => 'datetime',
            'last_played_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Quiz, $this>
     */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }
}
