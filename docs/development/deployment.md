# Deploying Vocabia (one Linux server with Docker Compose)

Chosen by the owner on 2026-11-28 (PRD §2 left production undefined). Everything runs in
Docker on one server: PostgreSQL, the PHP app, a scheduler and Caddy, which gets and
renews the HTTPS certificate for your domain automatically.

| Piece | File |
|---|---|
| Images (build, app, web) | `docker/prod/Dockerfile` |
| Stack | `compose.prod.yaml` |
| PHP / FPM settings | `docker/prod/php.ini`, `docker/prod/php-fpm.conf` |
| Web server | `docker/prod/Caddyfile` |
| Settings template | `docker/prod/production.example` |
| Shortcuts | `make prod-*` (see `make help`) |

## What you need

- A Linux server (Ubuntu 24.04 or Debian 13 recommended) with **4 GB RAM**, 2+ CPUs and
  20 GB disk. Smaller works for light traffic: lower `FPM_MAX_CHILDREN`.
- A domain or subdomain, e.g. `quiz.example.com`, with an **A record** (and AAAA for
  IPv6) pointing at the server.
- Ports **80 and 443** open to the internet (Caddy needs 80 for the certificate).

## First deployment

1. **Install Docker** on the server (official guide: docs.docker.com/engine/install),
   then let your user run it: `sudo usermod -aG docker $USER` and log in again.
   Install `make` and `git`: `sudo apt install -y make git`.
2. **Get the code:**
   ```bash
   git clone <your repository URL> vocabia && cd vocabia
   ```
3. **Create the settings file** `.env` from the template and fill in every `<...>`:
   ```bash
   cp docker/prod/production.example .env
   nano .env
   ```
   - `APP_DOMAIN` and `APP_URL`: your domain (`APP_URL` with `https://`).
   - `DB_PASSWORD`: a long random password: `openssl rand -base64 32`.
   - `APP_KEY`: build first (step 4), then run
     `docker compose -f compose.prod.yaml run --rm --no-deps --entrypoint php app artisan key:generate --show`
     and paste the `base64:…` value.
   - `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET`: from Google Cloud Console.
4. **Build the images:** `make prod-build` (a few minutes the first time).
5. **Google sign-in:** in Google Cloud Console → APIs & Services → Credentials → your
   OAuth client, add the authorised redirect URI
   `https://<your-domain>/auth/google/callback`. Publish the OAuth consent screen
   ("In production") so any Google account can sign in.
6. **Start and set up the database:**
   ```bash
   make prod-up
   make prod-migrate
   ```
7. **Check:** open `https://<your-domain>`. `make prod-ps` should show every service
   *healthy* (the scheduler shows *running*); `make prod-logs` shows the logs.

## Updating to a new version

```bash
git pull
make prod-build
make prod-up        # replaces the containers with the new images
make prod-migrate   # only if the release has new migrations
```

Players' runs in progress may be interrupted during the few seconds of the switch.

## Backups

```bash
make prod-backup    # writes backups/vocabia-<date>.sql.gz
```

Run it daily from cron and copy the `backups/` folder off the server, e.g.
`0 3 * * * cd /home/<you>/vocabia && make prod-backup`. To restore into an empty database:
`gunzip -c backups/<file>.sql.gz | docker compose -f compose.prod.yaml exec -T db psql -U vocabia -d vocabia`.

The Docker volumes `vocabia-prod_pgdata` (the database) and `vocabia-prod_caddy_data`
(certificates) hold all state. `make prod-down` keeps them; never delete them unless you
mean to lose the data.

## How it's set up, and why

- **Assets are built once** into the image (no Vite dev server); hashed files under
  `/build` are cached by browsers for a year.
- **PHP**: production `php.ini`, opcache never re-checks files (code can't change inside a
  container), 24 FPM workers by default (`FPM_MAX_CHILDREN`, about RAM / 60 MB), runs as
  `www-data`. On start, `php artisan optimize` caches config, routes, events and views.
- **Scheduler**: the `scheduler` service runs `php artisan schedule:work`, which runs the
  daily `cache:prune-expired` clean-up.
- **Security**: HTTPS only (HSTS), `SESSION_SECURE_COOKIE=true`, `APP_DEBUG=false`,
  security headers in the Caddyfile, PostgreSQL not published to the internet, secrets
  only in the server's `.env` (never in the image: see `.dockerignore`).
- **Trusted proxies** (`bootstrap/app.php`): private networks, which here means only
  Caddy on the Docker network: the app's port isn't published. If you put another proxy
  or CDN in front (e.g. Cloudflare), narrow this to that proxy's addresses.
- **Load**: tested locally with 100–200 simultaneous players
  (docs/milestones/final-review.md has the numbers). For much more, use a bigger server
  and raise `FPM_MAX_CHILDREN`.

## Before announcing the site

- Go through the "check by hand" lists at the end of each `docs/milestones/` file on
  the live site, including a phone and your real Google account.
- Replace the placeholder sounds in `resources/sounds/` with real MP3s if you have them
  (rebuild and redeploy).
