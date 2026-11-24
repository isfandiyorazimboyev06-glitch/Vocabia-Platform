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
- **Git:** create local commits only at agreed checkpoints. **Never push** without the
  owner's explicit permission. Never rewrite history or overwrite existing repository
  content.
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

_Filled in during Phase C_ (module layout, conventions).

## Commands

_Filled in during Phases B–C_ (`make` targets, test commands).
