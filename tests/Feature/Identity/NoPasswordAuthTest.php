<?php

// M0 exit criterion / PRD §2: sign-in is Google only. The starter kit's password-based
// auth routes are removed. (Moved from the M0 placeholder-page test in M5.)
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
