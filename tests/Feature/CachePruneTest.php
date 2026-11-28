<?php

use Illuminate\Support\Facades\DB;

// Expired rows in the database cache store (e.g. rate-limiter keys) are deleted daily.
it('deletes expired cache rows and keeps live ones', function () {
    DB::table('cache')->insert([
        ['key' => 'old', 'value' => 'x', 'expiration' => time() - 10],
        ['key' => 'live', 'value' => 'x', 'expiration' => time() + 600],
    ]);

    $this->artisan('cache:prune-expired')->assertSuccessful();

    expect(DB::table('cache')->pluck('key')->all())->toBe(['live']);
});

it('is scheduled daily', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('cache:prune-expired')->assertSuccessful();
});
