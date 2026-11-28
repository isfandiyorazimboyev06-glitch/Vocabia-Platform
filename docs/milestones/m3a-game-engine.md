# M3a Game engine (Gameplay backend): report

Status: **complete** 2026-11-28. All five owner decisions are resolved (below). The play
screen is M3b.

## Scope

| Source | Implemented |
|---|---|
| PRD §4 | `quiz_runs` (ULID id, user **or** guest token, mode, shuffled orders, ms timing), `run_answers`, `quiz_user_stats` |
| PRD §6 strict | Start returns only the first question, options in display order, no answer data. Answers are judged by the server clock: later than timer + 1.5 s grace is a timeout, whatever was clicked. Sudden death; the correct answer is never revealed. |
| PRD §6 casual | Start returns all questions plus `answer_hash = sha256(salt:id:correct_text)`. Submit re-checks every answer on the server and trusts times and reasons. |
| PRD §6 bookkeeping | One transaction: run status; quiz counters (not for the creator's runs); personal stats for signed-in users |
| PRD §5, Q3 | Other players' runs close on their next request (answer, submit or a new start) after unpublishing: overdue → `failed/timeout`, otherwise `abandoned` |
| PRD §10, Q6 | Run endpoints are owner-only; a guest who lost the cookie gets 403 |
| PRD §11, Q11 | 30 run starts per minute per user, or per guest token + IP; guests also 600 per minute per IP (decision 3; raised from 120 on 2026-11-28 for classrooms behind one IP) |
| Q1, Q2, Q4, Q5 | `is_test_run` for drafts. The creator's runs stay out of the public counters but count in personal stats. Strict timeouts record `time_ms` = the limit; casual has no grace. Gameplay-affecting draft edits delete test runs. |
| Q10 | `pgsql` group: concurrent starts leave exactly one open run (proven to fail without the lock); ms timestamps survive a PostgreSQL round trip |

Owner decisions (M3): test runs stay out of all stats; casual time over the limit is a
timeout; abandoned runs aren't counted.

## Fixed during review

- **Q5 broken for questions removed in the editor:** a bulk delete fired no model events.
  The editor now deletes question by question. Found by `prd-reviewer`.
- **Every question delete was cancelled:** my `deleting` listener returned `false`,
  which cancels the delete. This also hit the M2 editor once Gameplay was loaded. Fixed,
  with tests.
- **`run_answers.question_id`** is now a plain foreign key (PRD §4) instead of cascading,
  so deleting a question can't silently erase answer history (new migration).
- **Guests on one IP shared a single rate limit:** the guest-token middleware ran after
  the throttle. It now runs before it (middleware priority).
- **Test play of an incomplete draft** crashed or misbehaved. It now returns 422 listing
  what's missing (the publish checks). Confirmed by the owner (decision 1).
- **Deadlocks:** start and answer/submit transactions retry up to 3 times.
- **Casual answers sent as strings** (`"2"`) are now scored correctly.
- **Creator check** uses the public `Quiz::isCreatedBy()`, not the Quizzes policy.

## Verification

| Check | Result |
|---|---|
| `make check` | ✅ 227 tests, 799 assertions; Pint, Larastan, `vp check`, `vue-tsc` |
| `make test-pgsql` | ✅ 5 tests (concurrent starts, ms precision ×3, connection) |
| `make hooks-test` | ✅ 118 |
| Migrations on PostgreSQL 18 | ✅ |
| Reviews | Both reviewers: no answer leaks, no run IDOR. Findings fixed (above) or listed below. |

## Owner decisions (resolved 2026-11-28)

1. **Incomplete draft test play:** 422 unless the draft passes the publish checks.
   **Yes** (as implemented).
2. **Creator runs on their own *unpublished* quiz** count in the creator's personal
   stats (Q2 covers published quizzes). **Keep.**
3. **Guest start limit bypass** (a client that never sends the cookie gets a new token,
   and so a new bucket, every time). **Added:** guests are also limited to 600 (first 120) starts per
   minute per IP (`gameplay.guest_run_starts_per_minute_per_ip`), next to Q11's
   per-token limit.
4. **Double-sent strict answers.** **Added:** every strict answer body carries the
   question `number` (1-based), including timeout and focus-lost reports. A number
   other than the current question's gets 409 before anything is written. This extends
   the PRD §6 request body.
5. **Restarting to dodge a strict question** (restarting before the deadline abandons the
   run, and abandoned runs aren't counted, per Q3 and PRD §6). **Accepted as specified**;
   no change.

| Check after decisions 3–4 | Result |
|---|---|
| `make check` | ✅ 233 tests, 821 assertions |
| `make test-pgsql` | ✅ 5 tests |
