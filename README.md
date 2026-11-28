# Vocabia Platform

A learner-first, gamified vocabulary quiz web app. Anyone can play timed, sudden-death
multiple-choice quizzes. Signed-in users can also create and publish their own quizzes
in the Creator Studio.

**Status:** M0 (Foundation) is in progress. There are no product features yet.

## Stack

Laravel 13 · Inertia 3 · Vue 3 + TypeScript · Tailwind 4 · Wayfinder · PostgreSQL ·
Pest · Docker Compose with Caddy · Vite+. Sign-in is Google only.

## Documentation

- [Product requirements (PRD v2)](docs/product/quiz-prd-v2.pdf)
- [Resolved open questions Q1–Q14](docs/decisions/open-questions-resolved.md). These take
  precedence over the PRD.
- [Local development with Docker](docs/development/docker.md)
- [Testing](docs/development/testing.md)
- [Sound slots](docs/product/sounds.md)

## Quick start

Requires Docker with Compose v2 and GNU Make.

```bash
make build && make setup   # image, .env, dependencies, app key, migrations
make dev                   # Vite + HMR (second terminal)
make check                 # quality gate before every commit
make help                  # all commands
```

The site runs at `https://localhost`. Trust the local certificate first; see
[docker.md](docs/development/docker.md#trusting-the-local-certificate).

Code is organised into modules; see [app/Modules/README.md](app/Modules/README.md).
