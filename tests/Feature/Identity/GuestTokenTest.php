<?php

use App\Modules\Identity\Actions\CurrentGuestToken;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;

function guestCookie(TestResponse $response): ?Cookie
{
    return collect($response->headers->getCookies())
        ->first(fn (Cookie $cookie) => $cookie->getName() === 'guest_token');
}

// PRD §3: guests are identified by a random guest_token in a long-lived cookie.
it('gives a guest a random token cookie on the first visit', function () {
    $response = $this->get('/');

    $cookie = guestCookie($response);
    expect($cookie)->not->toBeNull()
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->isSecure())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('lax');
    $response->assertCookie('guest_token');
});

// Q6: refreshed on visits, with a maximum lifetime of 400 days.
it('sets the cookie to expire 400 days from the visit', function () {
    $this->freezeTime();

    $cookie = guestCookie($this->get('/'));

    expect($cookie->getExpiresTime())->toBe(now()->addDays(400)->getTimestamp());
});

it('keeps the same token on later visits and refreshes its expiry', function () {
    $this->freezeTime();
    $token = str_repeat('a', 40);

    $this->travel(10)->days();
    $response = $this->withCookie('guest_token', $token)->get('/');

    $response->assertCookie('guest_token', $token);
    expect(guestCookie($response)->getExpiresTime())->toBe(now()->addDays(400)->getTimestamp());
});

it('replaces a malformed token with a fresh one', function () {
    $response = $this->withCookie('guest_token', 'not-a-valid-token')->get('/');

    expect($response->getCookie('guest_token')->getValue())->toMatch('/^[A-Za-z0-9]{40}$/');
});

it('gives different guests different tokens', function () {
    $first = $this->get('/')->getCookie('guest_token')->getValue();
    $second = $this->get('/')->getCookie('guest_token')->getValue();

    expect($first)->not->toBe($second);
});

// Other modules (e.g. Gameplay, M3) read the token from the request on the first visit.
it('exposes the token to the app during the same request', function () {
    Route::middleware('web')->get('/_guest-token', fn () => request()->attributes->get('guest_token'));

    $response = $this->get('/_guest-token');

    expect($response->getContent())->toMatch('/^[A-Za-z0-9]{40}$/');
});

// PRD §3: guest history is not carried over at signup; signed-in users get no token.
it('does not issue or refresh a guest token for signed-in users', function () {
    $this->actingAs(User::factory()->create());

    expect(guestCookie($this->get('/')))->toBeNull();
});

it('lets other modules read the token through the CurrentGuestToken action', function () {
    Route::middleware('web')->get('/_guest-token-action', fn (Request $request) => (string) app(CurrentGuestToken::class)->handle($request));

    expect($this->get('/_guest-token-action')->getContent())->toMatch('/^[A-Za-z0-9]{40}$/');

    $this->actingAs(User::factory()->create());
    expect($this->get('/_guest-token-action')->getContent())->toBe('');
});
