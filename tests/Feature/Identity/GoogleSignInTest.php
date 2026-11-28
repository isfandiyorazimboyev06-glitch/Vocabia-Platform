<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Modules\Identity\Models\User;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as GoogleUser;

/**
 * @param  array<string, mixed>  $overrides
 */
function googleUser(array $overrides = []): GoogleUser
{
    return (new GoogleUser)->map([
        'id' => '109876543210987654321',
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'avatar' => 'https://lh3.googleusercontent.com/a/ada',
        ...$overrides,
    ]);
}

// PRD §10: GET /auth/google/redirect starts Google OAuth.
it('sends guests to Google to sign in', function () {
    config(['services.google' => [
        'client_id' => 'test-client-id',
        'client_secret' => 'test-secret',
        'redirect' => 'https://localhost/auth/google/callback',
    ]]);

    $location = $this->get('/auth/google/redirect')->assertRedirect()->headers->get('Location');

    expect(parse_url((string) $location, PHP_URL_HOST))->toBe('accounts.google.com');
});

// PRD §3: on first sign-in the account is created from Google's id, name, email, avatar.
it('creates the account on first sign-in and signs the user in', function () {
    Socialite::fake('google', googleUser());

    $this->get('/auth/google/callback')->assertRedirect('/');

    $user = User::query()->sole();
    expect($user->google_id)->toBe('109876543210987654321')
        ->and($user->name)->toBe('Ada Lovelace')
        ->and($user->email)->toBe('ada@example.com')
        ->and($user->avatar_url)->toBe('https://lh3.googleusercontent.com/a/ada');
    $this->assertAuthenticatedAs($user);
});

// PRD §3: the name and avatar refresh on every login (the email is kept).
it('refreshes name and avatar on later sign-ins without creating a second account', function () {
    $user = User::factory()->create([
        'google_id' => '109876543210987654321',
        'name' => 'Old Name',
        'email' => 'ada@example.com',
        'avatar_url' => 'https://lh3.googleusercontent.com/a/old',
    ]);
    Socialite::fake('google', googleUser([
        'name' => 'Ada King',
        'email' => 'ada.new@example.com',
        'avatar' => 'https://lh3.googleusercontent.com/a/new',
    ]));

    $this->get('/auth/google/callback')->assertRedirect('/');

    expect(User::query()->count())->toBe(1);
    $user->refresh();
    expect($user->name)->toBe('Ada King')
        ->and($user->avatar_url)->toBe('https://lh3.googleusercontent.com/a/new')
        ->and($user->email)->toBe('ada@example.com');
    $this->assertAuthenticatedAs($user);
});

it('clears the avatar when the Google account no longer has one', function () {
    $user = User::factory()->create(['google_id' => '109876543210987654321']);
    Socialite::fake('google', googleUser(['avatar' => null]));

    $this->get('/auth/google/callback');

    expect($user->refresh()->avatar_url)->toBeNull();
});

// M1 decision: stay signed in across browser restarts.
it('remembers the user after sign-in', function () {
    Socialite::fake('google', googleUser());

    $response = $this->get('/auth/google/callback');

    $remember = collect($response->headers->getCookies())
        ->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));
    expect($remember)->not->toBeNull();
});

it('returns the user to the page they wanted after signing in', function () {
    Route::middleware(['web', 'auth'])->get('/_members-only', fn () => 'ok');
    Socialite::fake('google', googleUser());

    $this->get('/_members-only')->assertRedirect('/auth/google/redirect');
    $this->get('/auth/google/callback')->assertRedirect('/_members-only');
});

// PRD §3: "Clicking either prompts Google sign-in" (members-only pages go to Google).
it('sends signed-out visitors of members-only pages to Google sign-in', function () {
    Route::middleware(['web', 'auth'])->get('/_members-only', fn () => 'ok');

    $this->get('/_members-only')->assertRedirect('/auth/google/redirect');
});

it('sends already signed-in users away from the sign-in routes', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/auth/google/redirect')->assertRedirect('/');
    $this->get('/auth/google/callback')->assertRedirect('/');
});

// Failures: the user stays signed out, no account is created, and a toast explains it.
it('handles a failed or cancelled sign-in safely', function (Closure $arrange, string $query) {
    $arrange();

    $this->get('/auth/google/callback'.$query)
        ->assertRedirect('/')
        ->assertSessionHas('inertia.flash_data', fn (array $flash) => $flash['toast']['type'] === 'error');

    $this->assertGuest();
    expect(User::query()->count())->toBe(0);
})->with([
    'cancelled on Google' => [fn () => Socialite::fake('google', googleUser()), '?error=access_denied'],
    'invalid OAuth state' => [fn () => Socialite::fake('google', fn () => throw new InvalidStateException), ''],
    'Google API error' => [fn () => Socialite::fake('google', fn () => throw new ClientException(
        'bad code', new PsrRequest('POST', 'https://oauth2.googleapis.com/token'), new PsrResponse(400),
    )), ''],
    'profile without email' => [fn () => Socialite::fake('google', googleUser(['email' => null])), ''],
    'profile without name' => [fn () => Socialite::fake('google', googleUser(['name' => '  '])), ''],
]);

it('refuses to attach a second Google account to an email that is already taken', function () {
    User::factory()->create(['google_id' => '111', 'email' => 'ada@example.com']);
    Socialite::fake('google', googleUser(['id' => '222', 'email' => 'ada@example.com']));

    $this->get('/auth/google/callback')->assertRedirect('/');

    $this->assertGuest();
    expect(User::query()->where('google_id', '222')->exists())->toBeFalse();
});

// Review fixes (M1): values longer than the columns, races, Inertia visits.
it('shortens an over-long name and drops an over-long avatar instead of failing', function () {
    Socialite::fake('google', googleUser([
        'name' => str_repeat('n', 300),
        'avatar' => 'https://lh3.googleusercontent.com/a/'.str_repeat('x', 300),
    ]));

    $this->get('/auth/google/callback')->assertRedirect('/');

    $user = User::query()->sole();
    expect(mb_strlen($user->name))->toBe(255)
        ->and($user->avatar_url)->toBeNull();
});

it('signs in the account that a simultaneous first sign-in just created', function () {
    // Simulate the race: another request creates the same Google account right after
    // this one checked the email and before it saves. (Inserted outside the save's own
    // transaction, as a concurrent request on another connection would be.)
    $raced = false;
    DB::listen(function (QueryExecuted $query) use (&$raced) {
        if (! $raced && str_contains($query->sql, 'exists') && str_contains($query->sql, '"email"')) {
            $raced = true;
            User::withoutEvents(fn () => User::factory()->create([
                'google_id' => '109876543210987654321',
                'email' => 'ada@example.com',
            ]));
        }
    });
    Socialite::fake('google', googleUser());

    $this->get('/auth/google/callback')->assertRedirect('/');

    expect($raced)->toBeTrue() // the simulated race really happened
        ->and(User::query()->count())->toBe(1);
    $this->assertAuthenticatedAs(User::query()->sole());
});

it('asks Inertia visits to navigate to Google instead of following the redirect', function () {
    config(['services.google' => [
        'client_id' => 'test-client-id',
        'client_secret' => 'test-secret',
        'redirect' => 'https://localhost/auth/google/callback',
    ]]);

    // A real Inertia visit sends the current asset version (otherwise Inertia answers 409
    // to reload the page itself).
    $version = (string) app(HandleInertiaRequests::class)->version(request());
    $response = $this->get('/auth/google/redirect', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version]);

    $response->assertStatus(409);
    expect(parse_url((string) $response->headers->get('X-Inertia-Location'), PHP_URL_HOST))
        ->toBe('accounts.google.com');
});
