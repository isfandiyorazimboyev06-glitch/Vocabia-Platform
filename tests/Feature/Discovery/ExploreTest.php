<?php

use App\Modules\Identity\Models\User;
use App\Modules\Quizzes\Enums\QuizMode;
use App\Modules\Quizzes\Enums\QuizStatus;
use App\Modules\Quizzes\Models\Quiz;
use Inertia\Testing\AssertableInertia as Assert;

// PRD §7 Explore (GET /): published, listed quizzes; sorts Popular (default) / Most
// played / Newest; search in title and description; mode filter. Q8: 24 per page.

/** A published, listed quiz without questions (fast; Explore doesn't need them). */
function exploreQuiz(array $attributes = []): Quiz
{
    return Quiz::factory()->create([
        'status' => QuizStatus::Published,
        'is_listed' => true,
        'published_at' => now(),
        'mode' => QuizMode::Strict,
        ...$attributes,
    ]);
}

/** @return list<string> the titles Explore shows for this query string */
function exploreTitles(string $query = ''): array
{
    $titles = [];
    test()->get('/'.$query)->assertOk()->assertInertia(function (Assert $page) use (&$titles) {
        $titles = array_column($page->toArray()['props']['quizzes'], 'title');
    });

    return $titles;
}

it('is the home page for everyone and shows quiz cards', function () {
    $creator = User::factory()->create(['name' => 'Ana', 'avatar_url' => 'https://example.test/a.png']);
    $quiz = Quiz::factory()->published()->create([
        'user_id' => $creator->id, 'title' => 'Colours', 'seconds_per_question' => 7,
        'upvotes_count' => 4, 'runs_count' => 9,
    ]);

    $html = $this->get('/')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('discovery/Explore')
            ->where('quizzes.0', [
                'ulid' => $quiz->ulid, 'title' => 'Colours', 'mode' => 'strict',
                'question_count' => 5, 'seconds_per_question' => 7, 'upvotes' => 4, 'plays' => 9,
                'creator' => ['name' => 'Ana', 'avatar_url' => 'https://example.test/a.png'],
            ])
            ->where('filters', ['sort' => 'popular', 'mode' => null, 'q' => '']))
        ->getContent();

    expect($html)->not->toContain(e($creator->email));
});

it('shows only published, listed quizzes', function () {
    exploreQuiz(['title' => 'Listed']);
    exploreQuiz(['title' => 'Unlisted', 'is_listed' => false]);
    Quiz::factory()->create(['title' => 'Draft']);
    exploreQuiz(['title' => 'Unpublished', 'status' => QuizStatus::Unpublished]);

    expect(exploreTitles())->toBe(['Listed']);
});

it('sorts by upvotes by default, or by plays or newest', function () {
    // Created in this order, but A was published last: Newest must follow
    // published_at, not creation order.
    exploreQuiz(['title' => 'Apple', 'description' => null, 'upvotes_count' => 5, 'runs_count' => 1, 'published_at' => now()->subDay()]);
    exploreQuiz(['title' => 'Berry', 'description' => null, 'upvotes_count' => 1, 'runs_count' => 9, 'published_at' => now()->subDays(3)]);
    exploreQuiz(['title' => 'Cherry', 'description' => null, 'upvotes_count' => 3, 'runs_count' => 5, 'published_at' => now()->subDays(2)]);

    expect(exploreTitles())->toBe(['Apple', 'Cherry', 'Berry'])
        ->and(exploreTitles('?sort=popular'))->toBe(['Apple', 'Cherry', 'Berry'])
        ->and(exploreTitles('?sort=plays'))->toBe(['Berry', 'Cherry', 'Apple'])
        ->and(exploreTitles('?sort=newest'))->toBe(['Apple', 'Cherry', 'Berry'])
        ->and(exploreTitles('?sort=plays&q=rr'))->toBe(['Berry', 'Cherry']);
});

it('breaks ties by the newest quiz', function () {
    exploreQuiz(['title' => 'First', 'upvotes_count' => 2]);
    exploreQuiz(['title' => 'Second', 'upvotes_count' => 2]);

    expect(exploreTitles())->toBe(['Second', 'First']);
});

it('searches title and description, ignoring case', function () {
    exploreQuiz(['title' => 'Kitchen Words', 'description' => null]);
    exploreQuiz(['title' => 'Animals', 'description' => 'Farm and KITCHEN garden']);
    exploreQuiz(['title' => 'Colours', 'description' => 'Bright']);

    expect(exploreTitles('?q=kitchen'))->toEqualCanonicalizing(['Kitchen Words', 'Animals'])
        ->and(exploreTitles('?q=%20colours%20'))->toBe(['Colours']);
});

it('treats % and _ in the search as plain text', function () {
    exploreQuiz(['title' => '100% Spanish']);
    exploreQuiz(['title' => 'snake_case words']);
    exploreQuiz(['title' => 'Other']);

    expect(exploreTitles('?q=%25'))->toBe(['100% Spanish'])
        ->and(exploreTitles('?q=_'))->toBe(['snake_case words']);
});

it('filters by mode, also with search', function () {
    exploreQuiz(['title' => 'Strict fruit', 'mode' => QuizMode::Strict]);
    exploreQuiz(['title' => 'Casual fruit', 'mode' => QuizMode::Casual]);
    exploreQuiz(['title' => 'Casual veg', 'mode' => QuizMode::Casual]);

    expect(exploreTitles('?mode=strict'))->toBe(['Strict fruit'])
        ->and(exploreTitles('?mode=casual&q=fruit'))->toBe(['Casual fruit']);
});

it('falls back to the defaults for invalid parameters', function () {
    exploreQuiz(['title' => 'Only']);

    foreach (['/?sort=evil&mode=both&page=abc', '/?sort[]=x&mode[]=strict&q[]=x&page[]=2'] as $url) {
        $this->get($url)->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters', ['sort' => 'popular', 'mode' => null, 'q' => ''])
                ->has('quizzes', 1));
    }
});

// Q8: 24 per page, numbered pagination; filters kept in the page links.
it('shows 24 quizzes per page', function () {
    foreach (range(1, 25) as $i) {
        exploreQuiz(['title' => "Quiz {$i}", 'upvotes_count' => $i]);
    }

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->has('quizzes', 24)
        ->where('pagination', ['current_page' => 1, 'last_page' => 2, 'total' => 25]));
    expect(exploreTitles('?page=2'))->toBe(['Quiz 1']);
});

it('sends a page past the end to the last page with the same filters', function () {
    exploreQuiz(['title' => 'Only', 'mode' => QuizMode::Casual]);

    $this->get('/?mode=casual&page=5')->assertRedirect('/?mode=casual&page=1');
});

// The PostgreSQL run of the search (LOWER … LIKE … ESCAPE), including non-ASCII text,
// which PostgreSQL lower-cases (SQLite's LOWER() only folds ASCII).
it('searches case-insensitively on PostgreSQL, including Cyrillic', function () {
    exploreQuiz(['title' => 'Русские слова']);
    exploreQuiz(['title' => '100% Spanish']);
    exploreQuiz(['title' => 'Other']);

    expect(exploreTitles('?q='.urlencode('РУССКИЕ')))->toBe(['Русские слова'])
        ->and(exploreTitles('?q=%25'))->toBe(['100% Spanish']);
})->group('pgsql');
