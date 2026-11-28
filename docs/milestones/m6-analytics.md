# M6 Creator analytics: report

Status: **complete** 2026-11-28. The owner's answers are recorded below.

## Scope

| Source | Implemented |
|---|---|
| PRD §7, §10 | `GET /studio/quizzes/{quiz}/stats`, creator only (`auth` + the Gate's `manage`); a "Stats" button in Creator Studio for published and unpublished quizzes |
| PRD §5 | Available after unpublishing. Drafts have only test runs (never counted, Q1), so they have no stats page (404). |
| Counted runs | Finished runs only, passed or failed (owner decision 4); never test runs (Q1) or the creator's own runs (Q2) |
| Totals | Runs, unique players (signed-in users + distinct guest tokens), pass rate |
| Per question | Correct rate (correct / times reached), most-picked wrong option (ties: lower option), average answer time over answers that picked an option (owner decision 5), timeout / wrong / focus-lost split |
| Per player | Name and avatar (never email), attempts, best result, first pass date; best first, then most attempts; 20 per page (owner decision 6). All guests as one "Guests" row. |
| PRD §6, §7 | Casual quizzes labelled "Self-reported" |
| M5 follow-up | Suggestions also show under the win / fail screen (owner decision M5 #2), not under "This quiz is no longer available" |

Read from `quiz_runs` and `run_answers` (Analytics may read Gameplay's models); portable
SQL, also run on PostgreSQL in the `pgsql` group.

## Verification

| Check | Result |
|---|---|
| `make check` | ✅ 304 tests, 1551 assertions; Pint, Larastan, `vp check`, `vue-tsc` |
| `make test-pgsql` | ✅ 10 tests, incl. the stats queries on PostgreSQL |
| Headless Chrome against `https://localhost` | ✅ 11/11: Studio → Stats; totals, 5 question cards, failure split, Guests row; strict not self-reported, casual self-reported; no emails; suggestions hidden during questions and shown under the fail screen; no console errors |

| Earlier browser checks (M3b, M4, M5) re-run | ✅ (the M3b "not enough plays" line now correctly shows stats: that seeded quiz has more than 10 runs) |
| `make hooks-test` | ✅ 118 |

## Fixed during review

- **Late casual answers counted in the average answer time.** A casual answer past the
  limit is a timeout (Q4) but keeps its chosen option; the average now only uses correct
  and wrong answers (owner decision M6 #5). Tested. Found by both reviewers.
- **Missing indexes on `run_answers`** (`quiz_run_id`, `question_id`): PostgreSQL doesn't
  index foreign keys by itself, so the stats page would scan every answer on the
  platform. New portable migration.
- **Suggestions under "This quiz is no longer available"** are now hidden (the owner's
  decision named the win / fail screens).
- **Tests added:** the creator never in the player list (Q2); test, abandoned and
  in-progress runs left out of per-question stats; attempts as the second sort key; the
  wrong-option tie-break.

## Owner decisions at plan approval (cited in code as "M6 #n")

Numbered 4–6 as asked (1–3 in that message were M5 review questions).

4. **Counted runs:** finished runs only (passed or failed); abandoned runs never count.
5. **Average answer time:** only answers that picked an option (correct or wrong);
   timeouts and focus loss are left out.
6. **Per-player list:** 20 per page, best result first, then more attempts.

## Owner decisions after review (cited as "M6 review #n", resolved 2026-11-28)

1. **Drafts have no stats page** (404, no Stats button): kept.
2. **The "Guests" row** stays at the end of the player table on every page: kept.
3. **Same best result:** more attempts rank higher: kept.
4. **Per-question stats leave out abandoned runs' answers** (finished runs only): kept.

## Check by hand

1. Creator Studio → "Stats" on a published quiz.
2. Play it from another browser (guest) and with another account; reload the stats.
3. A casual quiz shows "Self-reported".
