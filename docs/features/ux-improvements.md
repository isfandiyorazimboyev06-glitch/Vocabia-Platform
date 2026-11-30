# Feature: user-friendliness improvements

Status: **approved by the owner** 2026-11-28 (all eight, as proposed after a walkthrough
of every page on desktop, phone and dark mode). Presentation and guidance only: no game
or lifecycle rule changes.

1. **Friendly error pages.** 404, 403, 429 and (outside debug mode) 500/503 render
   inside the site layout with a clear message and "Back to Explore". An expired page
   (419) goes back with a "please try again" message. JSON endpoints keep JSON errors.
2. **"How to play" before Start:** one wrong answer or a timeout ends the run, the
   per-question timer, leaving the tab ends the run, what Strict / Casual mean, and the
   keys on desktop.
3. **Search on phones:** its own full-width row under the top bar.
4. **Avatar menu shortcuts:** "Explore" (added 2026-11-30 at the owner's request), "My plays"
   and "Creator Studio".
5. **Quiz editor guidance:** a live checklist of the publish requirements (5–15
   questions, mode, timer, each question complete with 4 different options and a
   correct one). The server's publish validation stays the authority.
6. **Styled confirmation dialogs** for "Delete draft" and "Unpublish" instead of the
   browser's pop-up.
7. **Welcome line on Explore for guests:** what Vocabia is, with a sign-in hint.
8. **Stats page on phones:** the three totals as compact tiles in one row.

## Built and verified (2026-11-28)

`make check` and the whole suite on PostgreSQL: 342 tests each; PostgreSQL concurrency
group 13; browser checks for all eight items on desktop and phone (plus the M3b–M6
checks again).

Notes on how it behaves:

- Error pages apply to page loads (GET). A failed form submit keeps Inertia's error
  dialog over the page, so unsaved edits (e.g. in the quiz editor) aren't lost.
- If the error page itself can't be built (e.g. the database is down), Laravel's plain
  error page is shown instead of a blank one.
- An expired session (419) goes back with a 303, which browsers follow with GET for
  every method (e.g. Save, Delete draft).
- Unknown URLs run through the web middleware (a catch-all 404 route) so the error
  page shows the signed-in layout; GET `/logout` is now a 404 instead of a 405 (a GET
  still never signs out).
- On phones the top-bar "Creator Studio" link is hidden so "Sign in with Google" fits;
  signed-in users have it in the avatar menu.

Fixed during review: blank 500 if the error page failed; 302 on an expired PUT/DELETE;
error pages replacing a page after a failed form submit; "How to play" said casual
results were self-reported (the server re-checks every answer); a duplicated Enter hint.
