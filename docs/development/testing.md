# Testing

Sources: PRD §2 and §12, [Q10](../decisions/open-questions-resolved.md#testing-and-infrastructure).

## Principles

- **Pest feature tests only.** There are no browser tests (PRD §12, §13).
- The default suite runs on **in-memory SQLite**. That keeps it fast and needs no running
  database.
- PostgreSQL is used for development and production. Migrations and queries must
  therefore work on both. That means no Postgres-only column types or SQL functions. The
  suggestion score's `log10` and `abs` (PRD §8) must work on SQLite too, or that term is
  computed in PHP.

## Optional PostgreSQL group (Q10)

Concurrency tests, such as racing run starts or double vote toggles, depend on real row
locking, which SQLite cannot reproduce. These tests:

- are tagged `->group('pgsql')`
- are **excluded** from the default run
- run against the Docker `db` service with `--group=pgsql`

How the group is excluded by default, and the exact command, are set up in Phase C.

## Required coverage (PRD §12)

- Strict timing: in time, past the limit, inside and beyond the grace period.
- Sudden-death outcomes.
- Hidden answers: strict payloads carry no answer data.
- Casual re-check rejects tampered answers.
- Lifecycle rules: immutability, draft-only delete, publish validation, unpublish effects.
- The vote toggle and the own-quiz rule.
- Creator runs are excluded from stats.
- Suggestion scoring and the per-creator cap.

The decisions in [`open-questions-resolved.md`](../decisions/open-questions-resolved.md)
(for example Q3, Q4, Q5, Q6 and Q7) add behaviour that needs tests as well.

## Checked by hand

WASD and touch layouts, focus-loss detection, the countdown, confetti and sound
(PRD §12).

## Quality gate

`make check` is the single command that must pass before every checkpoint commit and in
CI (Q12). Phase C defines what it runs.
