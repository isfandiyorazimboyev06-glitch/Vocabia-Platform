<?php

use Inertia\Testing\AssertableInertia as Assert;

// M0 exit criterion: the placeholder page renders. Replaced when Discovery builds Explore.
it('renders the placeholder page at the root URL', function () {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Welcome'));
});

// M0 exit criterion: the starter kit's password-based auth routes are removed.
it('has no password-based authentication routes', function (string $uri) {
    $this->get($uri)->assertNotFound();
})->with([
    '/login',
    '/register',
    '/forgot-password',
    '/reset-password/token',
    '/user/confirm-password',
    '/two-factor-challenge',
    '/email/verify',
    '/settings/profile',
    '/settings/security',
    '/dashboard',
]);
