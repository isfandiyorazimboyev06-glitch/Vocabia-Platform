---
name: feature-tests
description: Write Pest feature tests for Vocabia that prove PRD and Q1–Q14 rules, including the optional PostgreSQL group. Use when adding or changing behaviour in any module.
---

# Feature tests (Pest)

PRD §12: **Pest feature tests only, no browser tests.** Client-only behaviour (WASD and
touch layout, focus loss, countdown, confetti, sound) is checked by hand.

## Where and how

- `tests/Feature/<Module>/<Thing>Test.php`, written in the `it('…')` style.
  `RefreshDatabase` is applied automatically (`tests/Pest.php`), and the tests run on
  in-memory SQLite.
- Name each test after the rule it proves, e.g.
  `it('counts an answer past seconds_per_question + grace as a timeout')`.
- Use model factories with states (e.g. `Quiz::factory()->published()->listed()`),
  linked to models via `#[UseFactory(...)]`.
- Assert Inertia responses with `assertInertia(fn (Assert $page) => ...)`. Assert JSON
  gameplay responses for the exact keys sent, and for keys that must **not** be sent
  (answers in strict mode, user emails).
- Freeze or travel time for timing rules: `$this->travel(…)->seconds()` /
  `Carbon::setTestNow()`.

## Coverage the PRD requires (§12)

Strict timing (in time, past the limit, inside and beyond grace) · sudden-death outcomes
· hidden answers · casual re-check rejects tampering · lifecycle (immutability,
draft-only delete, publish validation, unpublish effects) · vote toggle and own-quiz rule
· creator runs excluded from stats · suggestion scoring and per-creator cap.

The decisions add more: Q1 `is_test_run`, Q2 creator runs in personal stats only, Q3
unpublish closing runs, Q4 timeout rows, Q5 test-run deletion triggers, Q6 guest cookie
and 403, Q7 unlisted voting, Q8 pagination sizes, Q11 rate limits and grace.

## PostgreSQL group (Q10)

Only for behaviour that needs real row locking (concurrent run starts, double vote
toggles):

```php
it('...', function () { ... })->group('pgsql');
```

These tests are excluded from `make test`. Run them with `make test-pgsql`, which uses
the `vocabia_testing` database.

## Done means

`make check` passes. Report the test count and what each new test proves.
