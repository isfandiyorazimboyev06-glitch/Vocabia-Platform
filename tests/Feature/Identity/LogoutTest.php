<?php

use App\Modules\Identity\Models\User;

// PRD §10: POST /logout signs out.
it('signs the user out', function () {
    $this->actingAs(User::factory()->create());

    $this->post('/logout')->assertRedirect('/');

    $this->assertGuest();
});

it('only accepts POST for logout', function () {
    $this->actingAs(User::factory()->create());

    // A GET never signs out (no CSRF-free logout). It lands on the friendly 404 page:
    // the catch-all route answers unknown GET URLs (docs/features/ux-improvements.md #1).
    $this->get('/logout')->assertNotFound();

    $this->assertAuthenticated();
});

it('is harmless when already signed out', function () {
    $this->post('/logout')->assertRedirect('/');

    $this->assertGuest();
});

// Owner decision (M1): logging out starts a fresh guest; the old guest token is dropped.
it('forgets the old guest token so the next visit is a fresh guest', function () {
    $oldToken = str_repeat('a', 40);
    $this->actingAs(User::factory()->create());

    $response = $this->withCookie('guest_token', $oldToken)->post('/logout');

    $forgotten = collect($response->headers->getCookies())
        ->first(fn ($cookie) => $cookie->getName() === 'guest_token');
    expect($forgotten)->not->toBeNull()
        ->and($forgotten->isCleared())->toBeTrue();

    $this->assertGuest();

    // The browser drops the cleared cookie; the test client would keep resending it.
    $this->defaultCookies = [];
    $next = $this->get('/')->getCookie('guest_token')->getValue();
    expect($next)->toMatch('/^[A-Za-z0-9]{40}$/')->not->toBe($oldToken);
});
