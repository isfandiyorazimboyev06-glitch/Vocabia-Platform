<?php

namespace App\Modules\Quizzes\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /studio/quizzes/{quiz}/publish { is_listed } (PRD §10). The choice is made again
 * on every publish (PRD §5).
 */
final class PublishQuizRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'is_listed' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'is_listed.required' => 'Choose Listed or Unlisted.',
        ];
    }
}
