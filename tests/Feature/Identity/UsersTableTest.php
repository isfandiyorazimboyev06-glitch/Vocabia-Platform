<?php

use App\Modules\Identity\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

// PRD §4 users: id, google_id (unique), name, email (unique, private), avatar_url
// (nullable), remember_token, timestamps. No passwords (Google sign-in only, §2).
it('matches the PRD users schema', function () {
    expect(Schema::getColumnListing('users'))->toEqualCanonicalizing([
        'id', 'google_id', 'name', 'email', 'avatar_url', 'remember_token', 'created_at', 'updated_at',
    ])
        ->and(Schema::hasTable('password_reset_tokens'))->toBeFalse();
});

it('requires a unique google_id', function () {
    User::factory()->create(['google_id' => '123']);

    expect(fn () => User::factory()->create(['google_id' => '123']))->toThrow(QueryException::class);
});

it('does not let request data mass-assign the google_id', function () {
    $user = new User(['google_id' => 'attacker', 'name' => 'Eve']);

    expect($user->google_id)->toBeNull();
});

it('requires a unique email', function () {
    User::factory()->create(['email' => 'ada@example.com']);

    expect(fn () => User::factory()->create(['email' => 'ada@example.com']))->toThrow(QueryException::class);
});
