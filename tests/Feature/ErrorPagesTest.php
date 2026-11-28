<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Models\Quiz;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

// Friendly error pages inside the site layout (docs/features/ux-improvements.md #1).

it('shows a friendly 404 for unknown URLs, with the signed-in layout', function () {
    $user = User::factory()->create(['name' => 'Ada']);

    $this->actingAs($user)->get('/no/such/page')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ErrorPage')
            ->where('status', 404)
            ->where('auth.user.name', 'Ada'));
});

// A missing quiz fails in route model binding, before the Inertia middleware shares
// its props: the page must still get them.
it('shows a friendly 404 for a missing quiz, with shared props', function () {
    $this->actingAs(User::factory()->create(['name' => 'Ada']))->get('/q/01jzzzzzzzzzzzzzzzzzzzzzzz')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ErrorPage')
            ->where('auth.user.name', 'Ada')
            ->has('recent_plays'));
});

it('shows a friendly 403 for someone else’s studio quiz', function () {
    $quiz = Quiz::factory()->create();

    $this->actingAs(User::factory()->create())->get("/studio/quizzes/{$quiz->id}/edit")
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('ErrorPage')->where('status', 403)->missing('quiz'));
});

it('keeps JSON errors for JSON requests', function () {
    $this->postJson('/runs/01jzzzzzzzzzzzzzzzzzzzzzzz/answers', ['number' => 1, 'displayed_index' => 0])
        ->assertNotFound()
        ->assertJsonStructure(['message']);
});

it('sends an expired page back with a message, with a 303 for any method', function (string $method) {
    Route::middleware('web')->match(['POST', 'PUT', 'DELETE'], '/_test/expired', fn () => throw new TokenMismatchException);

    $this->from('/')->call($method, '/_test/expired')
        ->assertStatus(303)
        ->assertRedirect('/')
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'This page expired. Please try again.']);
})->with(['POST', 'PUT', 'DELETE']);

it('leaves failed form submits alone, so unsaved edits are kept', function () {
    $quiz = Quiz::factory()->published()->create();

    $this->actingAs($quiz->creator)
        ->withHeaders(['X-Inertia' => 'true'])
        ->put("/studio/quizzes/{$quiz->id}", ['title' => 'x'])
        ->assertForbidden()
        ->assertHeaderMissing('X-Inertia');
});

it('renders the error page for Inertia visits too', function () {
    $version = app(HandleInertiaRequests::class)->version(request());

    $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version])
        ->get('/no/such/page')
        ->assertNotFound()
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'ErrorPage');
});

it('falls back to the plain error page if the error page itself fails', function () {
    config(['app.debug' => false]);
    $this->actingAs(User::factory()->create());
    Inertia\Inertia::share('recent_plays', fn () => throw new RuntimeException('database down'));
    Route::middleware('web')->get('/_test/boom2', fn () => throw new RuntimeException('boom'));

    $response = $this->get('/_test/boom2')->assertStatus(500);

    expect((string) $response->getContent())->not->toBe('');
});

it('keeps the health check working', function () {
    $this->get('/up')->assertOk();
});

it('shows a friendly 500 unless debugging', function (bool $debug, bool $friendly) {
    config(['app.debug' => $debug]);
    Route::middleware('web')->get('/_test/boom', fn () => throw new RuntimeException('boom'));

    $response = $this->get('/_test/boom')->assertStatus(500);

    if ($friendly) {
        $response->assertInertia(fn (Assert $page) => $page->component('ErrorPage')->where('status', 500));
    } else {
        // Laravel's debug page, with the real error, not the friendly page.
        expect((string) $response->getContent())->toContain('boom')
            ->not->toContain('&quot;component&quot;:&quot;ErrorPage&quot;');
    }
})->with(['production' => [false, true], 'debug' => [true, false]]);
