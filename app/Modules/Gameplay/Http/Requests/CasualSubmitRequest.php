<?php

namespace App\Modules\Gameplay\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /runs/{run}/submit with the answer log
 * [{ question_id, chosen_option_index (original) | null, reason?, time_ms }] (PRD §6).
 */
final class CasualSubmitRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'answers' => ['required', 'list', 'min:1', 'max:15'],
            'answers.*.question_id' => ['required', 'integer', 'distinct'],
            'answers.*.chosen_option_index' => ['present', 'nullable', 'integer', 'between:0,3'],
            'answers.*.reason' => ['nullable', 'string', 'in:timeout,focus_lost'],
            'answers.*.time_ms' => ['required', 'integer', 'min:0', 'max:600000'],
        ];
    }
}
