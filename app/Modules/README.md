# Modules

Vocabia is a **modular monolith**: one Laravel app, with code grouped by product area.
Each module maps to a part of the PRD. Approved in M0 Phase C.

| Module | Owns | Tables |
|---|---|---|
| `Identity` | Google sign-in, guest token, logout (PRD §3, Q6) | `users` |
| `Quizzes` | Authoring, lifecycle, publish validation, Creator Studio (§4, §5, §7) | `quizzes`, `questions` |
| `Gameplay` | Strict and casual runs, timing, end-of-run bookkeeping (§6, Q3–Q5) | `quiz_runs`, `run_answers` |
| `Progress` | My plays, sidebar recent plays, "Your stats" (§7, Q2) | `quiz_user_stats` |
| `Voting` | Upvote toggle and its rules (§9, Q7) | `quiz_votes` |
| `Discovery` | Explore, quiz page, suggestions (§7, §8, Q8) | none (reads) |
| `Analytics` | Creator stats page (§7) | none (reads) |

## Layout of a module

```
app/Modules/<Module>/
├── Actions/          one class per operation, e.g. StartRun. The module's public API
├── Models/           Eloquent models owned by the module
├── Enums/
├── Http/Controllers/ thin: validate, call an Action, return an Inertia page or JSON
├── Http/Requests/    form requests (validation)
├── Policies/
├── routes.php        loaded with the `web` middleware group
└── <Module>ServiceProvider.php   extends App\Modules\ModuleServiceProvider
```

Create only the folders a module actually needs.

Outside `app/`:

- Inertia pages: `resources/js/pages/<module>/…` (kebab-case module folder)
- Module UI components: `resources/js/components/<module>/…`
- Shared UI primitives: `resources/js/components/ui/…` (from the starter kit)
- Tests: `tests/Feature/<Module>/…`
- Migrations: the central `database/migrations/` (one ordered history; every
  migration must work on PostgreSQL **and** SQLite)
- Factories: `database/factories/`, linked to models with `#[UseFactory(...)]`

## Dependency rules

Dependencies flow one way, and there are no cycles:

```
Identity ◀── Quizzes ◀── Progress ◀── Gameplay
                 ▲            ▲
                 ├── Voting   ├── Discovery (also reads Voting)
                 └────────────┴── Analytics (also reads Gameplay)
```

| Module | May use |
|---|---|
| Identity | (nothing) |
| Quizzes | Identity |
| Progress | Identity, Quizzes |
| Gameplay | Identity, Quizzes, Progress |
| Voting | Identity, Quizzes |
| Discovery | Identity, Quizzes, Progress, Voting |
| Analytics | Identity, Quizzes, Gameplay |

- From another module, use only its **Models, Enums and Actions**, never its `Http`
  layer or `Policies`.
- **Writes go through the owning module's Actions.** For example, Gameplay records a
  result by calling a Progress Action and never writes `quiz_user_stats` itself.
  Reading another module's models is fine.

`tests/Arch/ModulesTest.php` enforces these rules as part of `make check`:

- the dependency table
- the allow-list: every module folder except `Models`, `Enums` and `Actions` is private
  to its module
- each module's `routes.php` may only reference its own module's classes

Frontend: the quiz page (`resources/js/pages/discovery/QuizPage.vue`) embeds the play
screen (`resources/js/components/gameplay/QuizPlayer.vue`), because PRD §6/§7 run the
game on the quiz page. This is a Vue-only Discovery → Gameplay composition; the PHP
modules stay independent (Discovery's controller never uses Gameplay), and the play
screen talks to Gameplay only through its JSON endpoints.

The "writes go through Actions" rule can't be checked mechanically, so it is enforced in
review (the `architecture-reviewer` agent).
