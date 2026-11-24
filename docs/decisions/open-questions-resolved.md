# Resolved Open Questions (Q1–Q14)

Status: **Accepted** · Recorded: 2026-11-24 · Applies from: M0

These are the product owner's answers to the open questions raised while reviewing
[`docs/product/quiz-prd-v2.pdf`](../product/quiz-prd-v2.pdf). They are recorded verbatim below.

**Precedence:** where an answer here refines or overrides the PRD, this document wins. The
cross-reference table at the end lists every PRD section that is affected.

---

## Gameplay and database

**Q1.** Yes, add `is_test_run` (boolean, default false) to `quiz_runs`. This is necessary to reliably distinguish draft test runs from normal runs.

**Q2.** Creator runs on their own published quizzes should appear in their personal My plays and `quiz_user_stats`, but must remain excluded from public quiz counters and creator analytics.

**Q3.** When an in-progress strict run is closed because its quiz was unpublished:
- If its deadline has passed, finalize it as `failed/timeout`.
- Otherwise, mark it `abandoned`.

Use the same RunAbandoner rules consistently.

**Q4.**
- Casual mode has no grace period. Its time limit is `seconds_per_question × 1000`.
- When a strict run times out, create a `run_answers` record with `failure_reason = timeout` and `time_ms` equal to the configured question time limit.

**Q5.** Only gameplay-affecting draft changes trigger test-run deletion: questions, options, correct answers, timer and mode. Title and description changes do not.

**Q6.**
- Refresh the guest token cookie on visits, with a maximum lifetime of 400 days.
- If a guest loses their cookie, they cannot resume the existing run. Return HTTP 403 when ownership cannot be verified.

## Product and UI

**Q7.**
- Users can remove their existing vote from an unlisted quiz.
- They cannot add a new vote while it is unlisted.
- Show the existing vote state and explain when voting is unavailable.

**Q8.**
- Explore: 24 items per page.
- My plays: 20 items per page.
- Use numbered pagination rather than infinite scroll.
- Preserve current sorting and mode filters when redirecting searches to Explore.

**Q9.**
- Put the light/dark/system appearance toggle in the top bar, accessible to both guests and signed-in users.
- Use Caddy as the webserver with automatic local HTTPS for phone testing.
- Document the certificate trust process for mobile devices.

## Testing and infrastructure

**Q10.** Yes, create an optional Pest test group for PostgreSQL concurrency tests (`--group=pgsql`). Keep the normal test suite running against in-memory SQLite.

**Q11.** Accept all proposed defaults:
- Database-backed cache and sessions.
- Synchronous queue (`QUEUE_CONNECTION=sync`).
- 30 run starts per minute per user, or per guest token + IP.
- 30 votes per minute per user.
- 1.5-second strict-mode grace period.

**Q12.**
- Yes, configure GitHub Actions CI.
- I have already created the GitHub repository. Inspect `git remote -v` and the repository configuration before making changes. If the remote URL is not configured, ask me for it.
- You are authorized to create the M0 checkpoint commits locally.
- Do not push commits to GitHub without asking for my explicit permission.
- Do not overwrite existing repository content or Git history.

**Q13.** English only for the initial v1 interface. Quiz content itself can support different languages.

**Q14.** Use MP3 for sound assets. Do not create or commit fake silent placeholder files during M0. Document the three sound slots for implementation later.

---

## Cross-reference to the PRD

| Q | PRD section(s) | Effect |
|---|---|---|
| Q1 | §4 `quiz_runs`, §5 Deletion | Adds a column the PRD schema does not have |
| Q2 | §4 `quiz_user_stats`, §6 End-of-run bookkeeping, §7 My plays | Clarifies which creator runs count where |
| Q3 | §5 Unpublishing effects | Refines "closed as abandoned": overdue runs become `failed/timeout` |
| Q4 | §4 `run_answers`, §6 Strict / Casual mode | Defines casual time limit and the timeout answer row |
| Q5 | §5 Lifecycle (draft editing, test play) | Defines when draft test runs are deleted |
| Q6 | §3 Guests, §10 run ownership | Cookie lifetime and the 403 rule |
| Q7 | §9 Voting | Refines "only on published, listed quizzes" for existing votes |
| Q8 | §7 Explore, My plays | Adds pagination sizes and style (PRD is silent) |
| Q9 | §2 Local dev, §7 Layout | Adds the appearance toggle; picks Caddy as the webserver |
| Q10 | §2 Database, §12 Testing | Adds an opt-in PostgreSQL test group |
| Q11 | §6 Strict grace, §11 Rate limits | Fixes the "for example" values as defaults |
| Q12 | — | Repository and CI working rules |
| Q13 | §13 Out of scope | UI language; quiz content language is free text |
| Q14 | §6 Sound | **Overrides** "wired to placeholder files": no placeholders are committed in M0 |
