---
name: phase-report
description: Finish a Vocabia phase, milestone or feature by verifying it and reporting to the owner without committing. Use at the end of any implementation step.
---

# Finishing a step

Agents **never commit or push** (CLAUDE.md). The owner does all Git writes. End every
step like this.

1. **Verify.** Run `make check` (and `make test-pgsql` / `make hooks-test` if relevant),
   plus any manual check the step needs (e.g. a page through `https://localhost`). Use
   the real output. If something failed or was skipped, say so.
2. **Check what Git would pick up.** Run `git status --short` and confirm that no secrets
   (`.env`), build output or generated Wayfinder files are about to be added.
3. **Report to the owner**:
   - what was built, mapped to PRD sections and Q-numbers
   - a verification table (check → result)
   - decisions you made and why, plus anything left open as a question
   - changed and new files
   - a suggested commit message, for example `M2: Creator Studio drafts (PRD §5, Q5)`
4. Name the next step and wait for the owner's approval before starting it.
