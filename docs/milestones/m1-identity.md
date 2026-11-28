# M1 Identity and layout: report

Status: **complete** 2026-11-28. The owner verified Google sign-in and logout in Chrome.

## Scope

| Source | Implemented |
|---|---|
| PRD §3 | Google-only accounts: created from id, name, email, avatar on first sign-in; name and avatar refresh on every sign-in; email private |
| PRD §4 | `users` = `id`, `google_id` (unique), `name`, `email` (unique), `avatar_url`, `remember_token`, timestamps. No password columns, no reset table |
| PRD §7 | Top bar (logo; appearance toggle; avatar menu or "Sign in with Google"); left sidebar with the guest "Sign in to track your progress" card |
| PRD §10 | `GET /auth/google/redirect`, `GET /auth/google/callback`, `POST /logout` |
| Q6 | `guest_token` cookie on a guest's first visit, refreshed every visit, 400 days, encrypted, HttpOnly, Secure, SameSite=Lax |
| Q9 | Light / dark / system toggle in the top bar for everyone |
| Q13 | English UI |

Owner decisions applied: "remember me" on sign-in; Google sign-in tested on desktop only;
search, Creator Studio link and recent plays added with their pages (M2/M4/M5); the guest
token is left alone for signed-in users.

## Design notes

- **Members-only routes** (`auth` middleware) send signed-out visitors to Google sign-in
  and back afterwards. From an Inertia visit, the redirect uses `Inertia::location`
  because an XHR can't follow a cross-origin redirect.
- **Failed sign-in** (cancelled, invalid state, Google error, incomplete profile, email
  taken by another Google account) leaves the user signed out with an error toast. Only
  the exception type and HTTP status are logged.
- **Other modules** read the guest token with `Identity\Actions\CurrentGuestToken`.
- `EnsureGuestToken` is registered by `IdentityServiceProvider` through the HTTP kernel.

## Verification

| Check | Result |
|---|---|
| `make check` | ✅ 72 tests, 223 assertions; Pint, Larastan, `vp check`, `vue-tsc` |
| `make test-pgsql`, `make hooks-test` | ✅ |
| Migration on PostgreSQL 18 | ✅ schema as PRD §4 (`\d users`), `password_reset_tokens` gone |
| Through Caddy | ✅ guest cookie attributes and 400-day `Max-Age`; redirect to `accounts.google.com` with the configured client and callback; logout without CSRF → 419 |
| Reviews | `architecture-reviewer`: no high-severity findings; medium/low fixed (length limits, sign-in race, Inertia redirect, log hygiene, public guest-token Action, migration notes). `prd-reviewer`: no conflicts; added tests for email uniqueness and server-rendered appearance |
| Page in a real browser (headless Chrome, dev server) | ✅ top bar, sign-in button, guest card, appearance toggle render |
| Real Google sign-in and logout in Chrome | ✅ owner |

Found during the owner's check: the Vite dev server sent the wrong CORS origin, so pages
rendered blank while `make dev` ran (`curl` checks had missed it). Fixed with
`server.cors` in `vite.config.ts`. Browser rendering is now part of verification.

## Decisions (owner, M1)

1. **Logout starts a fresh guest:** the `guest_token` cookie is cleared at logout.
2. **Email collision: refuse.** A new Google account whose email already belongs to
   another account can't sign in. No automatic linking, since that is how accounts get
   taken over.
3. **Narrow screens:** the sidebar sits below the page content.

## Notes for later milestones

- M4 voting: `POST /q/{quiz}/vote` is an Inertia request. Signed-out voters need a
  client-side sign-in prompt or link, not a server redirect (PRD §3).
