# M5 Discovery: report

Status: **complete** 2026-11-28. The owner's answers are recorded below.

## Scope

| Source | Implemented |
|---|---|
| PRD §7 Explore, Q8 | `GET /` for everyone: published, listed quizzes. Sorts Popular (`upvotes_count`, default), Most played (`runs_count`), Newest (`published_at`); ties by newest id. Search in title and description (any case; `%` and `_` are literal). Mode filter All / Strict / Casual. 24 per page, numbered pagination. State in the URL (`?sort=&mode=&q=&page=`); invalid values fall back to the defaults; a page past the end redirects to the last page. |
| PRD §7 quiz card | Title, creator name and avatar, mode badge, question count, seconds per question, upvotes, plays; opens the quiz page |
| PRD §7 top bar, Q8, owner decision 2 | Search box next to the logo. On Explore it keeps the current sort and mode; from other pages the defaults apply. |
| PRD §8 | Up to 12 suggestions on the quiz page ("You might also like", below the stats, hidden during play, owner decision 4). Candidates: published, listed, not the current quiz, not passed by the signed-in viewer (guests: no passed filter, owner decision 3). Score `3·same creator + 2·(1 − |Δ pass rate|) + 1·log10(1 + upvotes)`, stats term 0.5 if either quiz has < 10 counted runs; weights in `config/discovery.php`; ≤ 3 per creator. One SQL query (ABS, LOG10, ROW_NUMBER) over the cached counters, no jobs. |
| PRD §2 | Portable SQL, proven on both databases: the scoring and search tests also run in the `pgsql` group |
| Owner decision 1 | The M0 placeholder (`Welcome.vue`, `PlaceholderPageTest`) is removed; the no-password-routes check moved to `tests/Feature/Identity/NoPasswordAuthTest.php` |

Search note: SQLite's `LOWER()` folds ASCII only, PostgreSQL folds all of Unicode. Dev
and production use PostgreSQL, where Cyrillic search ignores case (tested).

## Verification

| Check | Result |
|---|---|
| `make check` | ✅ 291 tests, 1391 assertions; Pint, Larastan, `vp check`, `vue-tsc` |
| `make test-pgsql` | ✅ 9 tests, incl. suggestion scores and Cyrillic / wildcard search on PostgreSQL |
| Headless Chrome against `https://localhost` | ✅ 15/15: Explore cards, default sort, sort + mode in the URL, top-bar search keeping sort + mode on Explore and defaults elsewhere, search summary, card → quiz page, suggestions, Start after following a suggestion targets the new quiz, no console errors |

## Fixed during review

- **`/?mode[]=x` or `/?q[]=x` crashed the home page (HTTP 500).** Non-text parameters
  now fall back to the defaults (tested). Found by both reviewers.
- **The Newest sort test** couldn't tell `published_at` from creation order; it now can.
  Added tests for sort + search together and for the quiz page leaving out a signed-in
  viewer's passed quizzes.
- **Pass rates can't divide by zero** even if the 10-run threshold were set to 0.

Noted, no change now: suggestions are computed on every full quiz-page view (one query
over all listed quizzes). Fine at this scale; `Inertia::defer` or a short cache can be
added if the catalogue grows.

## Owner decisions at plan approval (cited in code as "M5 #n")

1. **The M0 placeholder is removed**; Explore takes `/`. The no-password-routes test moved
   to `tests/Feature/Identity/NoPasswordAuthTest.php`.
2. **Top-bar search:** on Explore it keeps the current sort and mode (Q8); from other
   pages the defaults apply (Popular, All).
3. **Guests' suggestions** have no "already passed" filter: only signed-in users have
   personal stats, and Discovery may not read Gameplay's guest runs.
4. **Suggestions** sit below the stats on the quiz page ("You might also like"), hidden
   during play.

## Owner decisions after review (cited as "M5 review #n", resolved 2026-11-28)

1. **"Neutral 0.5":** the stats factor (1 − |Δ pass rate|) becomes 0.5, then is
   multiplied by w_stats. Kept.
2. **Suggestions on the result screens:** shown under the win / fail screen as a "what
   next" (still hidden during the countdown and questions). Done.
3. **Weights** stay overridable through environment variables, defaults 3/2/1.

Also: the search box takes up to 100 characters (longer input is cut), not stated in
the PRD.

## Check by hand

1. `https://localhost`: switch sorts and the mode filter; the URL follows.
2. Search from the top bar on Explore (sort/mode kept) and from a quiz page (defaults).
3. Open a quiz: "You might also like" below the stats; it hides while playing.
4. With more than 24 quizzes: numbered pages.
