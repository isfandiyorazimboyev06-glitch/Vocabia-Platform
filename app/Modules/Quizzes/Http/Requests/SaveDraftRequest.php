<?php

namespace App\Modules\Quizzes\Http\Requests;

use App\Modules\Quizzes\Actions\PublishQuiz;
use App\Modules\Quizzes\Enums\QuizMode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Draft save validation (PRD §5): length limits only, so a draft may be incomplete.
 * Limits from PRD §4. Max 15 questions per draft (owner decision M2).
 */
final class SaveDraftRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'mode' => ['nullable', Rule::enum(QuizMode::class)],
            'seconds_per_question' => ['nullable', 'integer', 'between:2,10'],
            'questions' => ['present', 'array', 'max:'.PublishQuiz::MAX_QUESTIONS],
            'questions.*.id' => ['nullable', 'integer', 'distinct'],
            'questions.*.prompt' => ['nullable', 'string', 'max:200'],
            'questions.*.options' => ['required', 'list', 'size:4'],
            'questions.*.options.*' => ['nullable', 'string', 'max:80'],
            'questions.*.correct_option_index' => ['nullable', 'integer', 'between:0,3'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'questions.max' => 'A quiz can have at most '.PublishQuiz::MAX_QUESTIONS.' questions.',
            'questions.*.prompt.max' => 'The prompt may not be longer than 200 characters.',
            'questions.*.options.*.max' => 'An option may not be longer than 80 characters.',
        ];
    }
}
