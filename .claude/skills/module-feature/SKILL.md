---
name: module-feature
description: Build a PRD feature (backend and/or frontend) inside one of the Vocabia modules (Identity, Quizzes, Gameplay, Progress, Voting, Discovery, Analytics). Use for any milestone work that adds routes, Actions, models, Inertia pages or game logic.
---

# Building a feature in a module

Vocabia is one Laravel 13 + Inertia 3 + Vue 3 app (PRD §2). There is no separate API or
frontend app. Follow these steps in order. Stop and ask the owner whenever the PRD and
the decisions don't settle something. Never invent requirements.

## 1. Read the sources first

1. `docs/decisions/open-questions-resolved.md`: Q1–Q14 **override** the PRD.
2. `docs/product/quiz-prd-v2.pdf`: read the sections for this feature (schema §4,
   lifecycle §5, gameplay §6, pages §7, suggestions §8, voting §9, routes §10, rate
   limits §11, testing §12).
3. `app/Modules/README.md`: module ownership and dependency rules.

Write down which PRD sections and Q-numbers the feature implements. You'll need them in
the plan and in the report.

## 2. Plan and get approval

Present a short plan before writing code:

- the module(s) touched, with every cross-module use checked against the dependency
  table in `app/Modules/README.md`
- routes (exactly as in PRD §10), Actions, models, migrations, policies, Inertia pages
- the tests that prove each PRD rule
- anything unresolved, as questions

Wait for the owner's approval.

## 3. Backend

```
app/Modules/<Module>/
  Actions/           one public method per class (e.g. StartRun::handle()). Business rules live here
  Models/  Enums/    models owned by this module; backed enums for PRD enum columns
  Http/Controllers/  thin: authorize, validate (Form Request), call an Action, return Inertia/JSON
  Http/Requests/     validation incl. PRD length limits
  Policies/          creator-only studio, run ownership (user_id or guest_token, Q6)
  routes.php         loaded with the `web` middleware group by the module provider
```

- Write to another module's tables only through that module's Actions.
- Use `DB::transaction()` where the PRD says "one transaction" (§6 end-of-run, §9 vote).
- Rate limiters (§11, Q11) and config values (grace, suggestion weights) are registered
  and read by the owning module's provider.
- Migrations: follow the `portable-migration` skill.

## 4. Frontend (Inertia + Vue)

- Pages: `resources/js/pages/<module>/<Page>.vue`, rendered with
  `Inertia::render('<module>/<Page>', [...])`.
- Components: `resources/js/components/<module>/`. Reuse `resources/js/components/ui/`.
- Links and forms use Wayfinder imports (`@/routes/...`, `@/actions/...`). Never
  hard-code URLs. The generated files appear while `make dev` runs or after `make check`.
- Send only the props the page needs. Never send answer data in strict mode (§6), and
  never send a user's email (§3).
- Interface text is English only (Q13).

## 5. Tests and checks

- Follow the `feature-tests` skill. Every PRD rule you implemented gets a test.
- Run `make check` (and `make test-pgsql` if you added `pgsql` tests). Both must pass.
- If you can, ask the `prd-reviewer` and `architecture-reviewer` agents to review the
  changed files.

## 6. Finish

Follow the `phase-report` skill. Never commit or push: the owner does that.
