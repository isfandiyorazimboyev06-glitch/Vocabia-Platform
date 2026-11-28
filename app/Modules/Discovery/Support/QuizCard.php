<?php

namespace App\Modules\Discovery\Support;

use App\Modules\Quizzes\Models\Quiz;

/**
 * The quiz card on Explore and in suggestions (PRD §7): title, creator name and avatar,
 * mode badge, question count, seconds per question, upvotes, plays. Never an email.
 * Expects `creator` loaded and `questions_count` counted.
 */
final class QuizCard
{
    /**
     * @return array{ulid: string, title: string, mode: string|null, question_count: int, seconds_per_question: int|null, upvotes: int, plays: int, creator: array{name: string, avatar_url: string|null}}
     */
    public static function from(Quiz $quiz): array
    {
        return [
            'ulid' => $quiz->ulid,
            'title' => $quiz->title,
            'mode' => $quiz->mode?->value,
            'question_count' => (int) $quiz->getAttribute('questions_count'),
            'seconds_per_question' => $quiz->seconds_per_question,
            'upvotes' => $quiz->upvotes_count,
            'plays' => $quiz->runs_count,
            'creator' => [
                'name' => $quiz->creator->name,
                'avatar_url' => $quiz->creator->avatar_url,
            ],
        ];
    }
}
