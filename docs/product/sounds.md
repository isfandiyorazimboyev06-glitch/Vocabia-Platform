# Sound Slots

Status: **Documented only.** Implementation comes in a later milestone.

Sources: PRD §6 (Sound), [Q14](../decisions/open-questions-resolved.md#testing-and-infrastructure).

## Slots

| Slot | File | When it plays |
|---|---|---|
| In-game loop | `resources/sounds/game-loop.mp3` | During a run |
| Fail | `resources/sounds/fail.mp3` | When the run ends in a fail |
| Win | `resources/sounds/win.mp3` | When the run is passed |

- Format: **MP3** (Q14).
- **No placeholder files.** Q14 overrides the PRD's "wired to placeholder files". No silent
  or fake audio is created or committed during M0. The real files are added when the
  sound feature is built.

## Mute

There is a mute toggle, remembered per device in `localStorage`. Access to `localStorage`
is wrapped in `try/catch` because it can throw, for example in private browsing (PRD §6).
