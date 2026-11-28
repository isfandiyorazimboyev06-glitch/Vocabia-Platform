# M4 Progress and Voting: report

Status: **complete** 2026-11-28. The owner's answers are recorded below.

## Scope

| Source | Implemented |
|---|---|
| PRD §7 My plays, Q8 | `GET /plays` (sign-in): every quiz the user has played, most recent first, 20 per page with numbered pagination. Each entry: Passed ✓ / Attempted, attempts, best result, first passed date, "Play again" (opens the quiz page, owner decision 2). |
| PRD §5, owner decision 1 | Unpublished quizzes show as "Unavailable" (attempts and best stay, no Play again). Their creator, who can still play them, sees "Unpublished" with Play again. |
| PRD §7 layout, owner decision 3 | Sidebar for signed-in users: the 5 most recently played quizzes (title, ✓ when passed, "Unavailable") and "Show all". Guests keep the sign-in card. Shared by Progress as the lazy `recent_plays` prop; refreshed after each run. |
| PRD §4, §9 | `quiz_votes` (unique user + quiz). `POST /q/{quiz:ulid}/vote` toggles; the vote row and `quizzes.upvotes_count` change in one transaction with the quiz row locked (counter via the Quizzes `AdjustUpvotes` Action). |
| PRD §9, §3 | Signed-in only (guests are sent to Google sign-in and back to the quiz page); published, listed quizzes; not your own quiz; playing not required. Votes on someone else's draft 404. |
| Q7 | On an unlisted quiz an existing vote can be removed but not added again; the quiz page shows the vote state and explains why voting is unavailable |
| PRD §11, Q11 | 30 votes per minute per user (`config/voting.php`) |
| PRD §7 quiz page | Upvote button and count (published quizzes; on their own unpublished quiz the creator sees the count, button disabled) |

## Verification

| Check | Result |
|---|---|
| `make check` | ✅ 273 tests, 1207 assertions; Pint, Larastan, `vp check`, `vue-tsc` |
| `make test-pgsql` | ✅ 7 tests, including concurrent votes by 6 users and one user's simultaneous double toggle (counter = vote rows) |
| Headless Chrome against `https://localhost` | ✅ 16/16: guest vote → Google sign-in; own quiz: vote disabled with the reason; vote on, persists, off; signed-in win shows the attempt number; sidebar updates after the run; "Show all" → My plays entry; "Play again" → quiz page; no console errors |

Test data in the dev database (browser checks, safe to keep or delete): users
"Vocabia E2E check" and "Vocabia E2E author", their "E2E …" quizzes, and a login session
for "Vocabia E2E check" (created locally for the signed-in browser check).

## Fixed during review

- **My plays page past the end** (`/plays?page=99`) now redirects to the last page; the
  empty message depends on the total, not the page.
- **Sidebar query** loads only the columns it needs (2 queries on every signed-in page,
  tested).
- **Sidebar label** for the creator's own unpublished quiz: "Unpublished", as in My plays.
- **Guests on an unlisted quiz** see "Voting is only open on listed quizzes" before
  signing in (Q7 "explain").
- **Vote rate limit** shows "Too many votes. Please wait a minute." under the button
  instead of an error page.
- **Tests added:** sidebar labels, the creator's own runs in My plays (Q2), the own-quiz
  rule before the unlisted rule, the double-toggle race.

Also fixed: the win confetti kept falling on the next page after navigating away; it is
now cleared when the play screen closes.

## Owner decisions at plan approval (cited in code as "M4 #n")

1. **A creator's own unpublished quiz** shows "Unpublished" with Play again to its creator;
   everyone else sees "Unavailable" (My plays and sidebar).
2. **"Play again" opens the quiz page**; the player presses Start.
3. **Sidebar entries:** title + ✓ when passed; "Unavailable" for unpublished quizzes.

## Owner decisions after review (cited as "M4 review #n", resolved 2026-11-28)

1. **Toggle semantics:** keep the PRD §9 toggle (two tabs or a retry add then remove the
   vote; the count stays correct).
2. **Votes on a quiz that is later unpublished** stay counted and can't be removed (PRD
   §9 literally; Q7's remove-only rule is for unlisted quizzes).

## Check by hand

1. Signed in, play a quiz: it appears at the top of the sidebar (✓ if passed).
2. "Show all" → My plays: status, attempts, best, first passed date, Play again.
3. Upvote someone else's listed quiz, reload, remove the vote.
4. Your own quiz: the vote button is disabled with "You can't vote on your own quiz."
5. Signed out, press the vote button: Google sign-in, then back on the quiz page.
