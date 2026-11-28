<?php

namespace App\Modules\Voting\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Models\Quiz;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An upvote (PRD §4 quiz_votes, §9). Written only by the Voting ToggleVote Action, in
 * the same transaction as quizzes.upvotes_count.
 *
 * @property int $id
 * @property int $user_id
 * @property int $quiz_id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read User $user
 * @property-read Quiz $quiz
 */
class QuizVote extends Model
{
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
