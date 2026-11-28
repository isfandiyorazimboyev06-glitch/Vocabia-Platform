# M0 Foundation: completion report

Status: **complete**, verified 2026-11-28 (Phase E). No product features are built in M0.

## Exit criteria

| Criterion | Result | Evidence |
|---|---|---|
| All Docker services start | ✅ | `make up` from fresh containers: `db`, `app`, `webserver` all healthy |
| Laravel placeholder page renders | ✅ | `https://localhost` → 200 over verified TLS, Inertia component `Welcome`, in both built-asset and dev mode; Pest `PlaceholderPageTest` |
| Vite HMR works | ✅ | `wss://localhost:5173` upgrades through Caddy (101); editing `Welcome.vue` pushed an `update` to a connected client |
| Wayfinder works | ✅ | Adding a route in `app/Modules/Voting/routes.php` generated `wayfinderProbe()`; removing it cleaned up |
| Migrations run on PostgreSQL | ✅ | 3 migrations ran on PostgreSQL 18.7 (`vocabia`); `make test-pgsql` passes on `vocabia_testing` |
| `make check` passes | ✅ | Pint, Larastan (level 5), `vp check`, `vue-tsc`, Pest: 36 tests, 101 assertions |
| Password-based starter-kit auth removed | ✅ | Only `/` plus framework routes remain; Fortify uninstalled; 10 Pest checks return 404 for the old routes |
| Claude Code hooks and safeguards configured and tested | ✅ | `make hooks-test` 118/118; live blocks of a commit, a `.env` read and a `docs/decisions/` write |

## What M0 delivered

| Phase | Delivered |
|---|---|
| A | Docs: `CLAUDE.md`, decisions Q1–Q14, development and testing docs |
| B | Docker: PHP 8.5, Node 26, PostgreSQL 18, Caddy 2.11 with local HTTPS and a phone mode; `Makefile` |
| C | Laravel 13 Vue starter kit (Inertia 3, Wayfinder, Vite+); seven modules; Pest 5; Socialite installed; CI |
| D | `.claude/`: permissions, guard and format hooks with tests, four skills, two read-only reviewer agents |
| E | Verification. Fixes from the `architecture-reviewer`: email kept out of shared props and JSON; arch tests tightened (allow-list, `routes.php` scan) |

## Open items carried forward

| Item | When |
|---|---|
| Reshape `users` to PRD §4 (`google_id`, `avatar_url`, no password); drop the starter kit's password config and fillable `password` | M1 |
| Google sign-in flow, `POST /logout`, top bar and sidebar layout, appearance toggle (Q9) | M1 |
| Google OAuth rejects raw LAN IPs, so sign-in can't be tested on phones via `https://<LAN-IP>` | needs a decision (tunnel / real domain) |
| `trustProxies` trusts all private ranges and all forwarded headers; narrow to the proxy address and needed headers | when production deployment is defined |
| Analytics' creator-only stats must authorize via the Gate ability that Quizzes registers, not its own check | when Analytics is built |
| Guard false positives: rule 7 in `guard-bash.sh` blocks any command that mentions a protected path and contains `>` (even `2>&1`); text like `"git would add"` and `\.env` inside patterns also trips it | owner's call (fix proposed in the Phase D report) |
| Fresh-clone test: Docker Desktop doesn't share `/tmp`, so it must run from a folder under `/home` | optional |
