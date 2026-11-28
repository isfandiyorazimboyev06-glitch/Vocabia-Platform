# M3b Quiz page and play screen: report

Status: **complete** 2026-11-28. The owner's four answers are recorded below.

## Scope

| Source | Implemented |
|---|---|
| PRD §7 quiz page | `GET /q/{quiz:ulid}` (Discovery): title, description, creator (name, avatar), mode badge, question count, seconds per question, plays, general stats (pass rate, average reached; "Not enough plays yet" below 10 counted runs), your stats (signed-in), big Start button. No question or answer data is sent. |
| PRD §10, §5 | Drafts 404 for everyone but the creator (Gate `manage`). Unpublished quizzes show everyone but the creator "This quiz is no longer available" with no details (HTTP 200, `discovery/QuizUnavailable`). The numeric id 404s. |
| PRD §5, Q1 | Studio: "Test play" (drafts) and "Open" (published, unpublished) link to the quiz page. Draft runs are labelled "Test play: not counted". |
| PRD §6 shared | 3-2-1 countdown before the first question; sudden death; focus loss (`visibilitychange` → hidden) only while a question's timer runs, including a question that appears in an already hidden tab |
| PRD §6 strict | Countdown **before** `POST …/runs` (the server's clock starts there). Display-only timer that pauses on "checking…"; at 0 the client reports `timeout`. Every answer names its question `number` (M3a decision 4). |
| PRD §6 casual | The client shuffles questions and options, precomputes the SHA-256 hashes (SubtleCrypto) before the countdown, checks instantly, and submits the log; the server's verdict is what's shown |
| PRD §6 controls | Desktop (`(hover: hover) and (pointer: fine)`): WASD layout with key hints, W/A/S/D by physical key, Enter starts or retries. Touch: 2×2 grid, no hints, no hotkeys. |
| PRD §6 results | Fail: picked option red, or "Time's up" / "Tab left"; "Reached X/Y"; "Attempt #N · Best: X/Y" (signed-in); Retry. Win: confetti, "Perfect! Y/Y", attempt number, Retry or back to the quiz. The correct answer is never shown. Unpublished mid-run: "This quiz is no longer available". |
| PRD §6 sound, Q14 | Three MP3 slots in `resources/sounds/` (game loop, fail, win), placeholder tones; missing files are skipped; mute remembered per device (localStorage in try/catch) |

Owner decisions (M3b): stats on the quiz page now (upvotes in M4, suggestions in M5);
short placeholder tones; `canvas-confetti`; the next question appears straight away.

Not in the PRD but added as plain navigation: "Back to the quiz" also on the fail
screen. Errors from the run endpoints (429 rate limit, 422 incomplete draft with the
publish checks, 419 expired session, 409, 403) each show a message.

## Verification

| Check | Result |
|---|---|
| `make check` | ✅ 244 tests, 939 assertions; Pint, Larastan, `vp check`, `vue-tsc` |
| `make test-pgsql` | ✅ 5 tests |
| Headless Chrome against `https://localhost` (dev server) | ✅ quiz page; strict countdown-then-start, WASD win with confetti, wrong answer (red, not revealed), timeout, focus loss, a question appearing in a hidden tab, mute remembered, sounds loaded, plays counted, general stats from 10 runs; casual on a touch phone viewport: 2×2 grid, no hints, W ignored, instant checks, win and fail; unpublished quiz page; no console errors |

Test data in the dev database (made by the browser check, safe to keep or delete): the
user "Vocabia E2E check" and its quizzes "E2E strict quiz", "E2E casual quiz" and
"E2E unpublished quiz".

## Fixed during review

- **Unpublished quiz page** was a bare 404; PRD §5 asks for "This quiz is no longer
  available" to everyone but the creator (`prd-reviewer`).
- **No page reload after an "unavailable" result** (it would have opened Inertia's
  error dialog).
- **A question appearing in an already hidden tab** (player left during the countdown
  or "checking…") now fails as focus lost. Before, the timer ran unseen, allowing a
  lookup in another tab (`architecture-reviewer`).
- **No stuck screens:** requests time out after 15 s, and unexpected errors show the
  error screen with Try again / Back.
- **Mode is read at every start** (a creator can change a draft's mode between test
  plays).
- **Sound:** unmuting mid-run resumes the game loop; the slots are unlocked inside the
  Start gesture for iOS Safari.
- **Unpublished + stale answer:** the run is now closed on that request (PRD §5) before
  the stale-number check.

## Owner decisions (resolved 2026-11-28)

1. **"Back to the quiz" on the fail screen:** keep, as plain navigation.
2. **WASD by physical key position** (`KeyW`…): keep. Works with Cyrillic layouts; on
   AZERTY the hint reads W where the key is labelled Z.
3. **Upvote count** on the quiz page comes with the upvote button in M4 (Voting).
4. **Attempt number on the win screen** for signed-in players only, like the fail screen.

## Check by hand (PRD §12)

1. Open a published quiz on desktop: Enter → 3-2-1 → answer with W/A/S/D.
2. Win: confetti, win sound; Enter retries.
3. Fail by a wrong pick, by waiting out the timer, and by switching tabs mid-question.
4. Switch tabs during the countdown or "checking…" and come back quickly: the run
   continues. Stay away until the next question appears: it fails as "Tab left".
5. On a phone (`https://<LAN IP>`): 2×2 grid, no key hints.
6. Signed in: "Attempt #N · Best: X/Y" on the fail screen; your stats update.
7. Studio → a draft → "Test play"; an incomplete draft lists what's missing.
8. Mute, reload: still muted.
