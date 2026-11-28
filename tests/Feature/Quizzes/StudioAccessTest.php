<?php

use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Models\Quiz;
use Inertia\Testing\AssertableInertia as Assert;

// PRD §3: a guest clicking Creator Studio is prompted to sign in, then comes back to it.
it('returns guests to the Studio after Google sign-in', function () {
    $this->get('/studio')->assertRedirect('/auth/google/redirect');

    expect(session('url.intended'))->toBe(url('/studio'));
});

// PRD §3: guests can't use the Creator Studio ("prompts Google sign-in").
it('sends signed-out visitors to Google sign-in', function (string $method, string $uri) {
    $quiz = Quiz::factory()->create();

    $this->call($method, str_replace('{quiz}', (string) $quiz->id, $uri))
        ->assertRedirect('/auth/google/redirect');
})->with([
    ['GET', '/studio'],
    ['GET', '/studio/quizzes/create'],
    ['POST', '/studio/quizzes'],
    ['GET', '/studio/quizzes/{quiz}/edit'],
    ['PUT', '/studio/quizzes/{quiz}'],
    ['DELETE', '/studio/quizzes/{quiz}'],
    ['POST', '/studio/quizzes/{quiz}/publish'],
    ['POST', '/studio/quizzes/{quiz}/unpublish'],
    ['POST', '/studio/quizzes/{quiz}/duplicate'],
]);

// PRD §10: studio routes are creator-only.
it('forbids other users from touching someone else’s quiz', function (string $method, string $uri, string $state) {
    $quiz = match ($state) {
        'draft' => Quiz::factory()->withQuestions()->create(),
        'published' => Quiz::factory()->published()->create(),
        'unpublished' => Quiz::factory()->unpublished()->create(),
    };

    $this->actingAs(User::factory()->create())
        ->call($method, str_replace('{quiz}', (string) $quiz->id, $uri), ['is_listed' => true])
        ->assertForbidden();
})->with([
    ['GET', '/studio/quizzes/{quiz}/edit', 'draft'],
    ['PUT', '/studio/quizzes/{quiz}', 'draft'],
    ['DELETE', '/studio/quizzes/{quiz}', 'draft'],
    ['POST', '/studio/quizzes/{quiz}/publish', 'draft'],
    ['POST', '/studio/quizzes/{quiz}/unpublish', 'published'],
    ['POST', '/studio/quizzes/{quiz}/duplicate', 'unpublished'],
    ['POST', '/studio/quizzes/{quiz}/duplicate', 'published'],
    ['POST', '/studio/quizzes/{quiz}/publish', 'unpublished'],
]);

// PRD §7: "My quizzes" lists the creator's own quizzes with status, visibility, actions.
it('lists only the creator’s own quizzes with status, visibility and allowed actions', function () {
    $creator = User::factory()->create();
    $draft = Quiz::factory()->for($creator, 'creator')->withQuestions(3)->create();
    $listed = Quiz::factory()->for($creator, 'creator')->published()->create();
    $unlisted = Quiz::factory()->for($creator, 'creator')->published(listed: false)->create();
    $unpublished = Quiz::factory()->for($creator, 'creator')->unpublished()->create();
    Quiz::factory()->create(); // someone else's

    $this->actingAs($creator)->get('/studio')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('quizzes/Studio')
            ->has('quizzes', 4)
            ->where('quizzes', fn ($quizzes) => collect($quizzes)->keyBy('id')->pipe(fn ($byId) => $byId[$draft->id]['status'] === 'draft'
                && $byId[$draft->id]['question_count'] === 3
                && $byId[$draft->id]['can'] === ['edit' => true, 'delete' => true, 'publish' => true, 'unpublish' => false, 'duplicate' => false]
                && $byId[$listed->id]['is_listed'] === true
                && $byId[$listed->id]['can'] === ['edit' => false, 'delete' => false, 'publish' => false, 'unpublish' => true, 'duplicate' => true]
                && $byId[$unlisted->id]['is_listed'] === false
                && $byId[$unpublished->id]['can'] === ['edit' => false, 'delete' => false, 'publish' => true, 'unpublish' => false, 'duplicate' => true]
            )));
});

it('shows the new-quiz editor', function () {
    $this->actingAs(User::factory()->create())
        ->get('/studio/quizzes/create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('quizzes/Create'));
});

// For later modules (Analytics stats, any status): `manage` = the creator only.
it('grants the manage ability to the creator only, in every status', function (string $state) {
    $quiz = match ($state) {
        'draft' => Quiz::factory()->create(),
        'published' => Quiz::factory()->published()->create(),
        'unpublished' => Quiz::factory()->unpublished()->create(),
    };

    expect($quiz->creator->can('manage', $quiz))->toBeTrue()
        ->and(User::factory()->create()->can('manage', $quiz))->toBeFalse();
})->with(['draft', 'published', 'unpublished']);
