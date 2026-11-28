<?php

namespace App\Modules\Identity\Models;

use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A signed-in player or creator (PRD §3, §4). Accounts come only from Google sign-in.
 * The display name and avatar are public; the email is private and never shown.
 *
 * @property int $id
 * @property string $google_id
 * @property string $name
 * @property string $email
 * @property string|null $avatar_url
 * @property string|null $remember_token
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
// google_id is deliberately not fillable: only SignInWithGoogle sets it (forceFill).
#[Fillable(['name', 'email', 'avatar_url'])]
#[Hidden(['google_id', 'email', 'remember_token'])]
#[UseFactory(UserFactory::class)]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;
}
