<?php

use App\Modules\Identity\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

// PRD §3: "The email is never shown to anyone." The Google display name and avatar are
// public. Shared Inertia props reach every page's HTML, so they carry an explicit
// allow-list: no email, no google_id.
it('shares only the public name and avatar of the signed-in user', function () {
    $user = User::factory()->create(['email' => 'private@example.com', 'google_id' => '555000111']);

    $this->actingAs($user)
        ->get('/')
        ->assertOk()
        ->assertDontSee('private@example.com')
        ->assertDontSee('555000111')
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user', [
                'id' => $user->id,
                'name' => $user->name,
                'avatar_url' => $user->avatar_url,
            ]));
});

it('shares no user for guests', function () {
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('auth.user', null));
});

it('hides the email and google_id when a user is serialised', function () {
    $user = User::factory()->make(['email' => 'private@example.com', 'google_id' => '555000111']);

    expect($user->toArray())->not->toHaveKeys(['email', 'google_id'])
        ->and($user->toJson())->not->toContain('private@example.com')
        ->and($user->toJson())->not->toContain('555000111');
});
