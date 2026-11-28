# CLAUDE.md

Guidance for Claude Code and other agents working in this repository.

## Sources of truth (in order)

1. [`docs/decisions/open-questions-resolved.md`](docs/decisions/open-questions-resolved.md):
   resolved Q1–Q14. These override the PRD where they conflict.
2. [`docs/product/quiz-prd-v2.pdf`](docs/product/quiz-prd-v2.pdf): the product spec.
3. `docs/development/*.md`: how to run and test the project.

Do not invent requirements the PRD or the decisions do not state. If a requirement or
architectural decision is unresolved, **stop and ask** the product owner instead of
assuming.

## Stack

Laravel 13 Vue starter kit (Inertia 3, Vue 3 Composition API + TypeScript, Tailwind 4,
Wayfinder). Use the latest stable packages and no pre-releases. Sign-in is Google only,
through Socialite. The starter kit's password, registration, reset and verification flows
are removed. PostgreSQL is used in dev and prod, and in-memory SQLite in tests. Docker
Compose runs `db`, `app` and `webserver` (Caddy). The interface is English only (Q13).

## Hard rules

- **Portability:** migrations and queries must run on both PostgreSQL and SQLite. Do not
  use Postgres-only column types or SQL functions.
- **Tests:** Pest feature tests only, with no browser tests. See
  [`docs/development/testing.md`](docs/development/testing.md).
- **Git:** agents **never commit and never push**. The owner makes all commits and pushes.
  At the end of a phase, report the changed files and, if useful, a suggested commit
  message. Never rewrite history or overwrite existing repository content.
- **Safety:** do not run destructive commands or delete user data.
- **Secrets:** this repository is public. Never commit `.env`, keys or credentials.
- Run `make check` before every checkpoint commit (available from Phase C onward).

## Milestone M0: Foundation

No product features are built in M0.

| Phase | Scope |
|---|---|
| A | Repository and documentation |
| B | Docker infrastructure |
| C | Laravel foundation and modular architecture skeleton |
| D | Claude Code configuration (agents, skills, hooks, settings) |
| E | Verification and M0 exit criteria |

Exit criteria:

- All Docker services start successfully.
- The Laravel placeholder page renders.
- Vite HMR works.
- Wayfinder works.
- Migrations run successfully on PostgreSQL.
- `make check` passes.
- The starter kit's password-based authentication routes are removed.
- Claude Code hooks and safeguards are configured and tested.

## Architecture

A **modular monolith**. Read [`app/Modules/README.md`](app/Modules/README.md) before
adding code.

- Product code lives in `app/Modules/<Module>/` (Identity, Quizzes, Gameplay, Progress,
  Voting, Discovery, Analytics). Each module has a `<Module>ServiceProvider` (registered
  in `bootstrap/providers.php`) and a `routes.php`.
- Module dependencies are one-way and enforced by `tests/Arch/ModulesTest.php`. From
  another module, use only its Models, Enums and Actions. Writes go through the owning
  module's Actions.
- Inertia pages: `resources/js/pages/<module>/`. Tests: `tests/Feature/<Module>/`.
  Migrations: central `database/migrations/`.
- The User model is `App\Modules\Identity\Models\User` (PRD §4: `google_id`, `name`,
  `email`, `avatar_url`; no password). `email` and `google_id` are hidden from
  serialisation, and pages only ever receive `auth.user` = `id`, `name`, `avatar_url`.
- Signed-in user: `$request->user()`. Guest: `CurrentGuestToken::handle($request)`
  (Identity Action, null when signed in). It is set on every guest request by Identity's
  `EnsureGuestToken` middleware (PRD §3, Q6).
- Members-only routes use the `auth` middleware. Signed-out visitors are sent to
  Google sign-in and come back afterwards.
- Quizzes (M2): `Quiz` (numeric id internally, `ulid` in public URLs) and `Question`.
  The lifecycle (draft → published ⇄ unpublished) changes only through Quizzes Actions
  (`SaveDraft`, `PublishQuiz`, `UnpublishQuiz`, `DeleteDraft`, `DuplicateQuiz`).
  `QuizPolicy` is registered by the Quizzes provider; other modules check abilities by
  name through the Gate: `manage` = creator in any status (e.g. stats), `update` =
  creator and draft.
- Gameplay (M3a): runs are JSON endpoints (`POST /q/{quiz:ulid}/runs`,
  `POST /runs/{run}/answers` strict, `POST /runs/{run}/submit` casual). Only
  `RunPresenter` decides what leaves the server: never answer data in strict mode.
  End-of-run bookkeeping goes through `FinishRun`, which writes the Quizzes counters
  and the Progress stats via their Actions. Timing settings are in `config/gameplay.php`.
  Strict timing starts at `POST …/runs`, so the client runs the 3-2-1 countdown
  *before* calling it. Every strict answer sends the question `number`; a stale number
  gets 409 (so retries can't be scored against the next question).
- Quiz page and play screen (M3b): `GET /q/{quiz:ulid}` (Discovery) renders
  `discovery/QuizPage`; it never receives questions or answers. The play screen
  (`components/gameplay/QuizPlayer.vue`, logic in `composables/usePlayRun.ts`) calls the
  Gameplay endpoints through `lib/http.ts` (fetch + `X-XSRF-TOKEN`). Desktop vs touch
  uses the `pointer-fine:` Tailwind variant (`(hover: hover) and (pointer: fine)`).
  Sound slots are MP3s in `resources/sounds/` (see its README).
- Progress and Voting (M4): `GET /plays` (My plays) and the sidebar's `recent_plays`
  (shared lazily by `ProgressServiceProvider`) read `quiz_user_stats`. Votes go through
  `Voting\Actions\ToggleVote` (quiz row locked; counter via Quizzes `AdjustUpvotes`);
  `VoteRules` holds the PRD §9 / Q7 rules and the quiz page's vote state.
- Discovery (M5): `GET /` Explore (`Support/ExploreQuery`, 24 per page) and the quiz
  page's suggestions (`Support/Suggestions`, one SQL query; weights in
  `config/discovery.php`). Both render `Support/QuizCard`. The top-bar search keeps
  Explore's sort and mode.
- Analytics (M6): `GET /studio/quizzes/{quiz}/stats` (creator, `manage`; drafts 404)
  reads `quiz_runs` / `run_answers` through `Analytics/Support/QuizStats`. Counted runs:
  finished, not test runs, not the creator's own.
- New features beyond the PRD get an approved spec in `docs/features/<feature>.md`.
- **Public routes bind quizzes by ULID**: `{quiz:ulid}` (PRD §10), with a test that the
  numeric id returns 404. Unlisted quizzes are protected only by their unguessable link.
  Only creator-only `/studio` routes use the numeric `{quiz}`.
- Generated Wayfinder files (`resources/js/{actions,routes,wayfinder}`) are git-ignored.
  `make check` and `make dev` regenerate them.

## Commands

Everything runs in Docker through `make` (full list: `make help`; details in
[`docs/development/docker.md`](docs/development/docker.md)).

```bash
make up / make down        # start / stop the stack (volumes are kept)
make setup                 # first-time: .env (if missing), deps, app key, migrations
make dev                   # Vite + HMR (foreground) → https://localhost
make check                 # quality gate: Wayfinder, Pint, Larastan, vp check, vue-tsc, Pest
make test                  # Pest on in-memory SQLite (pgsql group excluded)
make test-pgsql            # Pest --group=pgsql on PostgreSQL (vocabia_testing)
make migrate               # migrations on PostgreSQL
make artisan cmd="..."     # also: make composer cmd="...", make npm cmd="..."
```

- Run Composer, npm and Artisan only inside the container (through `make`).
- `make db-reset` is destructive. Agents must never run it.
- Production (one server, Docker Compose): `compose.prod.yaml`, `docker/prod/`, `make prod-*`;
  see [`docs/development/deployment.md`](docs/development/deployment.md).
- `make check` = `composer check`. CI (`.github/workflows/ci.yml`) runs the same.

## Claude Code setup (M0 Phase D)

| Path | What it does |
|---|---|
| `.claude/settings.json` | Shared permissions. Safe `make`/read-only Git commands are allowed. Git writes, destructive DB/Docker commands, `sudo` and reading `.env` are denied. |
| `.claude/hooks/guard-bash.sh` | Before every shell command: blocks Git writes (only read-only Git is allowed), destructive DB/Docker/`rm -r` operations, `.env` access, shell writes to owner-only files, and Composer/npm/PHP/Node on the host. |
| `.claude/hooks/guard-files.sh` | Before Read/Edit/Write: blocks `.env*` (except `.env.example`). Also blocks edits to the PRD, `docs/decisions/`, the safeguards themselves, `vendor/`, `node_modules/`, generated Wayfinder files, lock files and `.git/`. |
| `.claude/hooks/format.sh` | After each edit: formats the file in the `app` container (Pint for PHP, `vp fmt` for Vue/TS/CSS/JSON). |
| `.claude/hooks/tests/run.sh` | `make hooks-test`: proves the guards allow safe commands and block dangerous ones. CI runs it too. |
| `.claude/skills/` | `module-feature`, `portable-migration`, `feature-tests`, `phase-report` |
| `.claude/agents/` | `prd-reviewer`, `architecture-reviewer` (read-only reviewers) |

- When a hook blocks something, follow its message. **Never try to work around a
  guard.** If a blocked action is genuinely needed, ask the owner.
- The PRD, `docs/decisions/`, `.claude/settings.json` and `.claude/hooks/` are
  owner-only. Propose changes; don't make them.
- Personal overrides go in `.claude/settings.local.json` (git-ignored).
