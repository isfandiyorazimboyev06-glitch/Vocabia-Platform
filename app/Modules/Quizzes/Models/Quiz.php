<?php

namespace App\Modules\Quizzes\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Enums\QuizMode;
use App\Modules\Quizzes\Enums\QuizStatus;
use Carbon\CarbonInterface;
use Database\Factories\QuizFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A quiz (PRD §4, §5). The numeric id is internal; `ulid` is used in public URLs.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string $title
 * @property string|null $description
 * @property QuizMode|null $mode
 * @property int|null $seconds_per_question
 * @property QuizStatus $status
 * @property bool $is_listed
 * @property CarbonInterface|null $published_at
 * @property int $upvotes_count
 * @property int $runs_count
 * @property int $passes_count
 * @property int $reached_sum
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read User $creator
 * @property-read Collection<int, Question> $questions
 */
// Status, counters, visibility and publish date change only through the Quizzes Actions.
#[Fillable(['title', 'description', 'mode', 'seconds_per_question'])]
#[UseFactory(QuizFactory::class)]
class Quiz extends Model
{
    /** @use HasFactory<QuizFactory> */
    use HasFactory, HasUlids;

    protected $attributes = [
        'status' => 'draft',
        'is_listed' => true,
    ];

    /**
     * The ULID is a secondary public key; the primary key stays numeric.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => QuizMode::class,
            'status' => QuizStatus::class,
            'seconds_per_question' => 'integer',
            'is_listed' => 'boolean',
            'published_at' => 'datetime',
            'upvotes_count' => 'integer',
            'runs_count' => 'integer',
            'passes_count' => 'integer',
            'reached_sum' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Questions in authoring order (PRD §4: position is authoring order only).
     *
     * @return HasMany<Question, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('position');
    }

    public function isDraft(): bool
    {
        return $this->status === QuizStatus::Draft;
    }

    public function isCreatedBy(?User $user): bool
    {
        return $user !== null && $this->user_id === $user->id;
    }
}
