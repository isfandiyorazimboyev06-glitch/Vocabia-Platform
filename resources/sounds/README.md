# Sound slots (PRD §6, Q14)

The play screen has three sound slots. Each is an MP3 in this folder:

| File | When it plays |
|---|---|
| `game-loop.mp3` | Looped while questions are on screen |
| `fail.mp3` | Once, when a run fails |
| `win.mp3` | Once, when a run is passed |

The current files are short synthesised placeholder tones (owner decision M3b). Replace a
file with the real effect under the same name; no code change is needed. A missing file
is skipped. The mute toggle is remembered per device (localStorage).
