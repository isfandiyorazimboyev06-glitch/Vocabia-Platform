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
| Backups | `docker/prod/backup.sh` (`make prod-backup`) |
| Shortcuts | `make prod-*` (see `make help`) |

## What you need

- A Linux server (Ubuntu 24.04 or Debian 13 recommended) with **4 GB RAM**, 2+ CPUs and
  20 GB disk. Smaller works for light traffic: lower `FPM_MAX_CHILDREN`.
- A domain or subdomain, e.g. `quiz.example.com`, with an **A record** pointing at the
  server's IPv4 address. **Don't add an AAAA (IPv6) record**: Docker's default network
  has no IPv6, so IPv6 visitors would all reach the app from one internal address and
  share one rate limit. The stack only listens on IPv4 for this reason.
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
   chmod 600 .env
   nano .env
   ```
   - `APP_DOMAIN` and `APP_URL`: your domain (`APP_URL` with `https://`).
   - `DB_PASSWORD`: a long random password: `openssl rand -base64 32`.
   - `APP_KEY`: build first (step 4), then run
     `docker compose -f compose.prod.yaml run --rm --no-deps --entrypoint php app artisan key:generate --show`
     and paste the `base64:…` value. The app refuses to start until this is a real key.
   - `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET`: from Google Cloud Console.
4. **Build the images:** `make prod-build` (a few minutes the first time).
5. **Google sign-in:** in Google Cloud Console → APIs & Services → Credentials → your
   OAuth client, add the authorised redirect URI
   `https://<your-domain>/auth/google/callback`. Publish the OAuth consent screen
   ("In production") so any Google account can sign in.
6. **Set up the database, then start:**
   ```bash
   make prod-migrate   # creates the tables (starts the database if needed)
   make prod-up
   ```
7. **Check:**
   - Open `https://<your-domain>`.
   - `make prod-ps`: `db` and `app` show *healthy*; `scheduler` and `web` show *running*.
     `make prod-logs` shows the logs.
   - Visit the site from your phone on mobile data, then check that the app sees real
     visitor addresses (not `172.x.x.x` Docker addresses):
     ```bash
     docker compose -f compose.prod.yaml exec db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "select ip_address, count(*) from sessions group by 1"'
     ```
8. **Back up the settings file:** copy `.env` somewhere safe off the server (a password
   manager is ideal). It holds `APP_KEY` and `DB_PASSWORD`, which the backups below do
   not contain (see "What to keep safe").

## Updating to a new version

```bash
git pull
make prod-deploy    # build → migrate → switch to the new containers
```

`prod-deploy` runs the migrations with the new image *before* the new code goes live, so
the database is always ready for it (it does nothing when there are no new migrations).
Players' runs in progress may be interrupted during the few seconds of the switch.

## Backups

```bash
make prod-backup    # writes backups/vocabia-<date>.sql.gz
```

- The file is readable only by you, is checked after writing, and backups older than
  14 days are deleted (`BACKUP_KEEP_DAYS=30 make prod-backup` keeps 30).
- If the dump fails, the command fails and leaves no file, so cron can email you.
- Run it daily from cron and copy the `backups/` folder off the server regularly:
  `0 3 * * * cd /home/<you>/vocabia && make prod-backup`.
- Backups never go into the images (`.dockerignore`).

**Restoring** (into an empty database, e.g. on a new server, with the same `.env`):

```bash
make prod-down
docker compose -f compose.prod.yaml up -d db     # only the database
gunzip -c backups/<file>.sql.gz | docker compose -f compose.prod.yaml exec -T db \
  sh -c 'psql -v ON_ERROR_STOP=1 --single-transaction -U "$POSTGRES_USER" -d "$POSTGRES_DB"'
make prod-up
```

If anything fails, the restore stops and changes nothing (`--single-transaction`).

### What to keep safe

| What | Where | Lose it and… |
|---|---|---|
| Database | volume `vocabia-prod_pgdata`, plus `backups/` | all quizzes, runs and users are gone |
| `.env` (`APP_KEY`, `DB_PASSWORD`, Google keys) | the server, plus your off-server copy | everyone is signed out, every guest loses their history, and a restored database won't accept a new password |
| HTTPS certificates | volume `vocabia-prod_caddy_data` | nothing serious: Caddy gets new ones |

`make prod-down` keeps the volumes; never delete them unless you mean to lose the data.

## How it's set up, and why

- **Assets are built once** into the image (no Vite dev server); hashed files under
  `/build` are cached by browsers for a year.
- **PHP**: production `php.ini`, opcache never re-checks files (code can't change inside a
  container), 24 FPM workers by default (`FPM_MAX_CHILDREN`, about RAM / 60 MB), runs as
  `www-data`, which can write only `storage/` and `bootstrap/cache`. On start,
  `php artisan optimize` caches config, routes, events and views.
- **Scheduler**: the `scheduler` service runs `php artisan schedule:work`, which runs the
  daily `cache:prune-expired` clean-up.
- **Logs**: Docker keeps at most 5 × 10 MB per service, so logs can't fill the disk.
- **Security**: HTTPS only (HSTS for this host), `SESSION_SECURE_COOKIE=true`,
  `APP_DEBUG=false`, security headers in the Caddyfile, dot-files never served,
  PostgreSQL not published to the internet, secrets only in the server's `.env` (never in
  the image: see `.dockerignore`).
- **Visitor addresses** (`bootstrap/app.php`): Caddy talks to PHP over FastCGI and passes
  the visitor's address directly, so no proxy is trusted and `X-Forwarded-For` is
  ignored. If you ever put a proxy or CDN in front (e.g. Cloudflare), trust exactly its
  addresses there, or every visitor will look like the CDN.
- **Load**: tested locally on this production stack with 100 and 200 simultaneous
  players: strict answers took about 35–45 ms, with no errors, and the quiz counters
  always matched the stored runs. For much more, use a bigger server and raise
  `FPM_MAX_CHILDREN`.

## Before announcing the site

- Go through the "check by hand" lists at the end of each `docs/milestones/` file on
  the live site, including a phone and your real Google account.
- Replace the placeholder sounds in `resources/sounds/` with real MP3s if you have them
  (then `make prod-deploy`).
