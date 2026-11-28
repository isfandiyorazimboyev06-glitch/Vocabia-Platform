<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// PRD §11 / Q11: the per-IP guest limit keys on $request->ip(). Caddy passes the
// visitor's address as REMOTE_ADDR over FastCGI, so forwarded headers are never trusted
// (bootstrap/app.php), even from a private address.
it('ignores X-Forwarded-For, so nobody can pick their own IP address', function (string $remote) {
    Route::get('/_test/ip', fn (Request $request) => $request->ip());

    $this->withServerVariables(['REMOTE_ADDR' => $remote])
        ->withHeader('X-Forwarded-For', '203.0.113.7')
        ->get('/_test/ip')
        ->assertOk()
        ->assertContent($remote);
})->with(['public address' => '198.51.100.20', 'private address' => '172.18.0.5']);
