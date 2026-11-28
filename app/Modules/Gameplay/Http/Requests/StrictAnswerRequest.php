<?php

namespace App\Modules\Gameplay\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /runs/{run}/answers with { number, displayed_index } or
 * { number, reason: "timeout" | "focus_lost" } (PRD §6). Exactly one of displayed_index
 * and reason. `number` is the question the client is answering (owner decision M3a #4):
 * a retried or double-sent answer must not be scored against the next question.
 */
final class StrictAnswerRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'number' => ['required', 'integer', 'min:1'],
            'displayed_index' => ['nullable', 'integer', 'between:0,3', 'required_without:reason', 'prohibits:reason'],
            'reason' => ['nullable', 'string', 'in:timeout,focus_lost', 'required_without:displayed_index'],
        ];
    }
}
