# Final review (after M6): report

Date: 2026-11-28. Two read-only reviewers (`prd-reviewer` over PRD §1–§13 and Q1–Q14;
`architecture-reviewer` over security, module boundaries, data integrity, portability,
frontend). No critical or high findings; every PRD §3–§11 bullet is implemented and every
§12 test area exists.

## Fixed

| Finding | Fix |
|---|---|
| `/studio/quizzes/abc/edit` (non-numeric id) → HTTP 500 on PostgreSQL (SQLite just 404s, so tests missed it) | Studio and stats routes accept only `[0-9]{1,18}` for `{quiz}`; tests in both the default and `pgsql` groups |
| Deleting a draft that another tab had just published could hard-delete a published quiz | `DeleteDraft` locks and re-reads the quiz before checking it's a draft; tested |
| Counter updates could write back a stale `updated_at` | `RecordCountedRun` / `AdjustUpvotes` keep the row's own value; tested |
| `RunAnswer` was fully unguarded | Explicit `$fillable` |
| Session cookie not marked Secure | `SESSION_SECURE_COOKIE=true` in `.env.example`; the owner added it to their own environment file, and the cookie is now sent with `secure` (checked) |
| Q11 queue default relied on `.env` | `config/queue.php` falls back to `sync` |
| PRD §3 "guest history not carried over at signup" untested | Test added |
| Confetti chunk failing to load gave an unhandled rejection | Caught; confetti skipped |
| Owner-decision numbers cited in code didn't match the milestone docs | M4–M6 docs now list plan decisions ("M5 #n") and review decisions ("M5 review #n") separately |

## Verification

| Check | Result |
|---|---|
| `make check` | ✅ 310 tests, 1576 assertions; Pint, Larastan, `vp check`, `vue-tsc` |
| `make test-pgsql` | ✅ 13 tests |
| `make hooks-test` | ✅ 118 |
| Browser checks (M3b, M4, M5, M6) | ✅ (M3b's "not enough plays" line expected: that seeded quiz now has > 10 runs) |

## For the owner (no change made)

1. **Account deletion doesn't exist.** If it is ever added, it needs a decision first:
   `quiz_votes` foreign keys are plain (deletion would fail for voters), while quizzes,
   runs and stats cascade (a user's published quizzes would disappear, against PRD §5,
   and counters would drift from the analytics rows).
2. **Trusted proxies** cover all private ranges. Safe behind this Caddy setup (it
   overwrites `X-Forwarded-For`); revisit for production, where a spoofed header could
   get around the per-IP guest limit.
3. **Search ignores case for non-ASCII text on PostgreSQL only** (dev and production).
   SQLite, used only by the tests, folds ASCII only.
4. **Guests and Creator Studio:** resolved by the owner. Guests now see the Creator
   Studio link too (PRD §3); clicking it goes to Google sign-in and back to Studio
   (tested, and checked in the browser).
5. **Analytics shows player avatars** next to names (avatars are public, PRD §3; §7 lists
   only the name).
