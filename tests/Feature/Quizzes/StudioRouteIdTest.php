<?php

use App\Modules\Identity\Models\User;

// Studio routes use the numeric quiz id. Anything else must be a 404, also on PostgreSQL,
// where comparing a bigint column with text raises an error instead of matching nothing.
it('404s studio URLs whose quiz id is not a number', function (string $uri) {
    $this->actingAs(User::factory()->create())->get($uri)->assertNotFound();
})->with([
    '/studio/quizzes/abc/edit',
    '/studio/quizzes/99999999999999999999/edit',
    '/studio/quizzes/abc/stats',
])->group('pgsql');

it('404s studio URLs whose quiz id is not a number (SQLite)', function (string $uri) {
    $this->actingAs(User::factory()->create())->get($uri)->assertNotFound();
})->with([
    '/studio/quizzes/abc/edit',
    '/studio/quizzes/abc/stats',
]);
