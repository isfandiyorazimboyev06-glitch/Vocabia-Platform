<?php

use App\Modules\Discovery\Support\Suggestions;
use App\Modules\Identity\Models\User;
use App\Modules\Progress\Models\QuizUserStat;
use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Models\Quiz;
use Inertia\Testing\AssertableInertia as Assert;

// PRD §8 suggestions: published, listed quizzes other than the current one that the
// viewer hasn't passed; score = 3 × same creator + 2 × (1 − |Δ pass rate|) (0.5 if
// either has < 10 counted runs) + 1 × log10(1 + upvotes); ≤ 3 per creator; ≤ 12.

function candidate(array $attributes = []): Quiz
{
    return Quiz::factory()->create([
        'status' => QuizStatus::Published,
        'is_listed' => true,
        'published_at' => now(),
        ...$attributes,
    ]);
}

/** @return array<string, float> title => score */
function scores(Quiz $current, ?User $viewer = null): array
{
    return Suggestions::for($current, $viewer)
        ->mapWithKeys(fn (Quiz $quiz) => [$quiz->title => round((float) $quiz->getAttribute('score'), 6)])
        ->all();
}

$scoring = function () {
    $author = User::factory()->create();
    $current = candidate(['user_id' => $author->id, 'runs_count' => 20, 'passes_count' => 10]); // pass rate 0.5

    candidate(['title' => 'Same author', 'user_id' => $author->id, 'runs_count' => 20, 'passes_count' => 10, 'upvotes_count' => 9]);
    candidate(['title' => 'Few runs', 'runs_count' => 5, 'passes_count' => 5, 'upvotes_count' => 99]);
    candidate(['title' => 'Far pass rate', 'runs_count' => 10, 'passes_count' => 10, 'upvotes_count' => 0]);

    // 3·1 + 2·(1 − 0) + log10(10) = 6;  0 + 2·0.5 + log10(100) = 3;  0 + 2·(1 − 0.5) + 0 = 1
    expect(scores($current))->toBe(['Same author' => 6.0, 'Few runs' => 3.0, 'Far pass rate' => 1.0]);
};

it('scores candidates as PRD §8 defines', $scoring);
it('scores candidates the same on PostgreSQL', $scoring)->group('pgsql');

it('uses the neutral stats term when the current quiz has fewer than 10 runs', function () {
    $current = candidate(['runs_count' => 9, 'passes_count' => 9]);
    candidate(['title' => 'Other', 'runs_count' => 50, 'passes_count' => 10, 'upvotes_count' => 0]);

    expect(scores($current))->toBe(['Other' => 1.0]); // 2 × 0.5
});

it('reads its weights from config', function () {
    config(['discovery.suggestions.weights' => ['author' => 0, 'stats' => 0, 'votes' => 2]]);
    $current = candidate();
    candidate(['title' => 'Voted', 'upvotes_count' => 99]);

    expect(scores($current))->toBe(['Voted' => 4.0]);
});

it('suggests at most 3 quizzes per creator', function () {
    $prolific = User::factory()->create();
    foreach (range(1, 5) as $i) {
        candidate(['title' => "Prolific {$i}", 'user_id' => $prolific->id, 'upvotes_count' => $i * 10]);
    }
    candidate(['title' => 'Someone else']);

    expect(array_keys(scores(candidate())))->toBe(['Prolific 5', 'Prolific 4', 'Prolific 3', 'Someone else']);
});

it('suggests at most 12 quizzes', function () {
    foreach (range(1, 14) as $i) {
        candidate(['upvotes_count' => $i]);
    }

    expect(Suggestions::for(candidate(), null))->toHaveCount(12);
});

it('leaves out the current, unlisted, unpublished and draft quizzes', function () {
    $current = candidate(['title' => 'Current']);
    candidate(['title' => 'Listed']);
    candidate(['title' => 'Unlisted', 'is_listed' => false]);
    candidate(['title' => 'Unpublished', 'status' => QuizStatus::Unpublished]);
    Quiz::factory()->create(['title' => 'Draft']);

    expect(array_keys(scores($current)))->toBe(['Listed']);
});

it('leaves out quizzes the viewer has passed, not ones only attempted', function () {
    $viewer = User::factory()->create();
    $passed = candidate(['title' => 'Passed']);
    $attempted = candidate(['title' => 'Attempted']);
    foreach ([[$passed, true], [$attempted, false]] as [$quiz, $didPass]) {
        (new QuizUserStat)->forceFill([
            'user_id' => $viewer->id, 'quiz_id' => $quiz->id, 'attempts' => 1,
            'best_reached' => 1, 'passed' => $didPass, 'last_played_at' => now(),
        ])->save();
    }

    $current = candidate();
    expect(array_keys(scores($current, $viewer)))->toBe(['Attempted'])
        // Owner decision M5 #3: guests have no personal stats, so nothing is excluded.
        ->and(array_keys(scores($current)))->toEqualCanonicalizing(['Passed', 'Attempted']);
});

it('leaves the viewer’s passed quizzes out of the quiz page’s suggestions', function () {
    $viewer = User::factory()->create();
    $current = Quiz::factory()->published()->create();
    $passed = candidate(['title' => 'Passed']);
    candidate(['title' => 'Fresh']);
    (new QuizUserStat)->forceFill([
        'user_id' => $viewer->id, 'quiz_id' => $passed->id, 'attempts' => 1,
        'best_reached' => 5, 'passed' => true, 'last_played_at' => now(),
    ])->save();

    $this->actingAs($viewer)->get("/q/{$current->ulid}")->assertInertia(fn (Assert $page) => $page
        ->has('suggestions', 1)
        ->where('suggestions.0.title', 'Fresh'));
});

it('puts the suggestions on the quiz page as quiz cards', function () {
    $current = Quiz::factory()->published()->create();
    $other = Quiz::factory()->published()->create(['title' => 'Try me']);

    $this->get("/q/{$current->ulid}")->assertInertia(fn (Assert $page) => $page
        ->has('suggestions', 1)
        ->where('suggestions.0.ulid', $other->ulid)
        ->where('suggestions.0.title', 'Try me')
        ->where('suggestions.0.question_count', 5)
        ->missing('suggestions.0.score'));
});
