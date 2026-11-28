<?php

namespace App\Modules\Gameplay\Models;

use App\Modules\Gameplay\Enums\FailureReason;
use App\Modules\Gameplay\Enums\RunStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Enums\QuizMode;
use App\Modules\Quizzes\Models\Quiz;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One play of a quiz (PRD §4, §6). The ULID id is used in URLs. Owned by exactly one of
 * user_id / guest_token. All fields are set by Gameplay Actions only (nothing fillable).
 *
 * @property string $id
 * @property int $quiz_id
 * @property int|null $user_id
 * @property string|null $guest_token
 * @property QuizMode $mode
 * @property bool $is_test_run
 * @property list<int> $question_order
 * @property array<int|string, list<int>>|null $option_orders question id => displayed → original index
 * @property string|null $salt
 * @property int $current_index
 * @property CarbonInterface|null $current_issued_at
 * @property RunStatus $status
 * @property FailureReason|null $failure_reason
 * @property int $reached
 * @property CarbonInterface $started_at
 * @property CarbonInterface|null $finished_at
 * @property-read Quiz $quiz
 * @property-read User|null $user
 */
class QuizRun extends Model
{
    use HasUlids;

    public $timestamps = false;

    /** Millisecond precision for timing (PRD §6). */
    protected $dateFormat = 'Y-m-d H:i:s.v';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => QuizMode::class,
            'is_test_run' => 'boolean',
            'question_order' => 'array',
            'option_orders' => 'array',
            'current_index' => 'integer',
            'current_issued_at' => 'datetime',
            'status' => RunStatus::class,
            'failure_reason' => FailureReason::class,
            'reached' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Quiz, $this>
     */
    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<RunAnswer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(RunAnswer::class);
    }

    public function isInProgress(): bool
    {
        return $this->status === RunStatus::InProgress;
    }

    /**
     * Run endpoints accept requests only from the run's owner (PRD §10, Q6).
     */
    public function isOwnedBy(?User $user, ?string $guestToken): bool
    {
        if ($this->user_id !== null) {
            return $user !== null && $user->id === $this->user_id;
        }

        return $user === null
            && $guestToken !== null
            && $this->guest_token !== null
            && hash_equals($this->guest_token, $guestToken);
    }

    public function questionCount(): int
    {
        return count($this->question_order);
    }
}
