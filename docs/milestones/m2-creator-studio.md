# M2 Creator Studio (Quizzes module): report

Status: **built and verified** 2026-11-28. Awaiting the owner's click-through in the
browser and one confirmation (below).

## Scope

| Source | Implemented |
|---|---|
| PRD §4 | `quizzes` (`ulid`, creator, title ≤80, description ≤500, mode, timer, status, `is_listed`, `published_at`, four counters at 0) and `questions` (position, prompt ≤200, 4 options ≤80, correct option) |
| PRD §5 | Lifecycle draft → published ⇄ unpublished. Published quizzes are immutable. Only drafts can be deleted (hard delete, cascade). Duplicate as draft: content only, no counters. Listed/Unlisted chosen on every publish; `published_at` = first publish. Publish validation: 5–15 questions, prompt, 4 non-empty options distinct ignoring case and outer spaces, correct option, timer 2–10, mode. Draft save: length limits only. |
| PRD §7 | My quizzes (status, visibility, allowed actions), draft editor (quiz fields + question CRUD), publish dialog, Creator Studio link in the top bar |
| PRD §10 | `GET /studio`, `GET /studio/quizzes/create`, `POST /studio/quizzes`, `GET …/{quiz}/edit`, `PUT/DELETE …/{quiz}`, `POST …/{quiz}/publish`, `…/unpublish`, `…/duplicate`; creator-only |

Owner decisions (M2): mode, timer and correct option may be empty in drafts and are
required at publish; drafts hold at most 15 questions; duplicates keep the title; My
quizzes is not paginated; questions keep the order added.

Deferred by design: test play, Q1 `is_test_run`, Q5 test-run deletion and the
run-closing unpublish effect (M3 Gameplay); the Stats action (Analytics); the public
quiz page (Discovery).

## Design notes

- All lifecycle changes go through Quizzes Actions. `SaveDraft` and `PublishQuiz` lock
  the quiz row in a transaction and re-check its status, so a save and a publish from two
  tabs can't produce a published quiz that was never validated.
- `QuizPolicy` mirrors PRD §5's "Allowed actions" table. `manage` (the creator, any
  status) is ready for the Analytics stats page.
- Studio URLs use the numeric id (PRD §10 `{quiz}`). Public routes must use
  `{quiz:ulid}` (recorded in CLAUDE.md).
- Saving re-bases the editor on the server's data, so new questions get their ids and
  the next save updates them instead of creating duplicates.

## Verification

| Check | Result |
|---|---|
| `make check` | ✅ 143 tests, 470 assertions; Pint, Larastan, `vp check`, `vue-tsc` |
| `make test-pgsql`, `make hooks-test` | ✅ |
| Migrations on PostgreSQL 18 | ✅ |
| Pages rendered (Inertia SSR) | ✅ My quizzes (list and empty), New quiz, Edit draft: all expected text present |
| Reviews | `prd-reviewer`: nothing severe; 3 untested rules → tests added. `architecture-reviewer`: no high severity; fixed the save/publish race (row locks), duplicate question ids (`distinct`), non-list options (`list`), added the `manage` ability, documented ULID binding for public routes |
| Click-through in the browser (create, edit, publish, unpublish, duplicate, delete) | ⏳ owner |

## Open

- **Title required in drafts:** a call made without explicit approval. PRD §5 says
  draft save checks length limits only, but §4 defines `title` as a non-null string.
  Confirm, or relax to allow an empty title.
