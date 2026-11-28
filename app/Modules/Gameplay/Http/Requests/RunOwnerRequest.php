<?php

namespace App\Modules\Gameplay\Http\Requests;

use App\Modules\Gameplay\Models\QuizRun;
use App\Modules\Identity\Actions\CurrentGuestToken;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for the run endpoints' requests. PRD §10: only the run's owner (user_id or
 * guest_token) may continue it; Q6: a guest who lost the cookie can't resume → 403.
 * Checked in authorize(), which runs before validation, so a stranger always gets 403
 * (never a 422 that would describe the expected body).
 */
abstract class RunOwnerRequest extends FormRequest
{
    public function authorize(CurrentGuestToken $guestToken): bool
    {
        $run = $this->route('run');

        return $run instanceof QuizRun && $run->isOwnedBy($this->user(), $guestToken->handle($this));
    }
}
