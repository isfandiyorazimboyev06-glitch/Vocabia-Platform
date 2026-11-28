# Local Development with Docker

Status: **Implemented** in M0 Phase B (infrastructure) and Phase C (Laravel app, Vite and
Wayfinder wiring).

## Quick start

```bash
make build && make setup   # first time: image, .env (if missing), deps, app key, migrations
make dev                   # second terminal: Vite + HMR
# open https://localhost   (trust the local certificate first, see below)
```

How the Laravel side is wired to this stack:

- `.env.example` points Laravel at the `db` service (`DB_HOST=db`, `DB_PORT=5432`), and
  `APP_URL=https://localhost`.
- `bootstrap/app.php` trusts proxy headers from private networks, so Laravel behind Caddy
  generates `https://` URLs and secure cookies.
- `vite.config.ts` makes Vite listen on `0.0.0.0:5173` inside `app` and advertise
  `https://localhost:5173` (origin and HMR over `wss`) through Caddy. Pages
  (`https://localhost`) and Vite (`:5173`) are different origins, so `server.cors` must
  allow `https://localhost`. Otherwise the browser blocks the module scripts and pages
  render blank while `make dev` runs. `curl` ignores CORS, so check this in a browser.
- The Wayfinder Vite plugin also watches `app/Modules/*/routes.php`, so module routes
  regenerate the typed routes while `make dev` runs.

Sources: PRD §2 (Local dev), [Q9](../decisions/open-questions-resolved.md#product-and-ui),
[Q11](../decisions/open-questions-resolved.md#testing-and-infrastructure).

## Services

Docker Compose (`compose.yaml`, project name `vocabia`) runs exactly three services
(PRD §2):

| Service | Image | Role |
|---|---|---|
| `db` | `postgres:18-trixie` | PostgreSQL. Databases `vocabia` (dev) and `vocabia_testing` (`--group=pgsql` tests) |
| `app` | `vocabia-app:dev` (built from `docker/app/Dockerfile`) | PHP-FPM, Composer, Node/npm and the Vite dev server |
| `webserver` | `caddy:2.11` | HTTPS for the app (443) and the Vite dev server (5173) |

```
 browser / phone ──HTTPS──▶ webserver (Caddy)
                              :443  ─ static files from public/, PHP via FastCGI ─▶ app:9000 (php-fpm)
                              :5173 ─ Vite dev server + HMR websocket ──────────▶ app:5173 (vite)
                                                                                   │
                                                                           db:5432 ◀┘ (PostgreSQL)
```

Production deployment is not defined yet (PRD §2), so nothing here is a production setup.

### Why PHP and Node share the `app` container

Wayfinder's Vite plugin runs `php artisan wayfinder:generate` whenever routes change. That
needs PHP and Node in the same container, so there is no separate `vite` service. This is
also why the generated Wayfinder files (`resources/js/actions`, `resources/js/routes`,
`resources/js/wayfinder`) are git-ignored: they are generated inside `app`.

Node is copied from the official `node` image into the PHP image. Both images must use
the same Debian release (`trixie`), so they share the same C library (glibc).

### Why Caddy

Caddy issues certificates from its own local certificate authority with no extra tooling
(Q9). HTTPS matters for phone testing because browsers only expose some APIs, such as
`SubtleCrypto`, which casual mode needs for answer hashes (PRD §6), in a secure context.
Plain `http://<lan-ip>` is not a secure context, so testing on a phone without HTTPS
would break casual mode.

### Files

| File | Purpose |
|---|---|
| `compose.yaml` | The three services, ports, volumes and health checks |
| `docker/app/Dockerfile` | The `app` image: PHP 8.5 with extensions, Node 26, Composer 2, `postgresql-client-18` |
| `docker/app/php.ini` | Dev PHP settings: UTC, 512M memory, OPcache revalidating on every request |
| `docker/app/php-fpm.conf` | FPM `/ping` endpoint for the container health check |
| `docker/caddy/Caddyfile` | Sites, local CA, LAN-IP support |
| `docker/postgres/init/01-testing-db.sql` | Creates `vocabia_testing` the first time `pgdata` is initialised |
| `Makefile` | Every developer command (`make help`) |

## Versions

Verified compatible in Phase B (2026-11-24):

| Component | Version | Constraint it satisfies |
|---|---|---|
| PHP | 8.5.x | Laravel 13 (`^8.3`), Pest 5 (`^8.4`), Pint, Larastan |
| Node.js | 26.x LTS | Vite+ 1.4 (`>=26`), Vite 8 / laravel-vite-plugin 3 (`>=22.12`) |
| PostgreSQL | 18.x | Chosen over 19 as the more established release |
| PostgreSQL client in `app` | 18.x (PGDG repository) | `pg_dump` must not be older than the server (`artisan schema:dump`) |
| Caddy | 2.11.x | |
| Composer | 2.x | |
| SQLite (in PHP) | 3.46 | Has `log10`/`abs`, needed by the suggestion score (PRD §8) |

To change a version, edit the `ARG`s in the Dockerfile or the image tags in
`compose.yaml`, then run `make build`. **A PostgreSQL major upgrade** (for example to 19)
cannot just change the tag. Data in `pgdata` belongs to its major version, so it needs a
dump and restore.

## Ports

| Host address | Goes to | Notes |
|---|---|---|
| `https://localhost` (443, plus 80 → redirect) | Laravel | Loopback only by default |
| `https://localhost:5173` | Vite dev server | Only while `make dev` runs. 502 otherwise |
| `127.0.0.1:5433` | PostgreSQL | For desktop database clients. Override with `DB_FORWARD_PORT` |

Default database credentials (dev only, loopback only): user `vocabia`, password `vocabia`.

**Why loopback only by default:** the dev site is not reachable from the network you are
on (for example café Wi-Fi). `make phone` opens it to the LAN on purpose, and `make up`
closes it again.

## Runtime defaults (Q11)

- Cache and sessions: database-backed.
- Queue: `QUEUE_CONNECTION=sync`. There is no queue worker service.

## Configuration variables

Every variable has a default, so no `.env` is needed for the containers. From Phase C,
Compose reads the same `.env` as Laravel.

| Variable | Default | Used for |
|---|---|---|
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `vocabia` | PostgreSQL credentials (shared with Laravel) |
| `DB_FORWARD_PORT` | `5433` | Host port for PostgreSQL |
| `APP_HOST` | `localhost` | The hostname Caddy serves |
| `LAN_IP` | empty | Set by `make phone` |
| `WEB_BIND` | `127.0.0.1` | Host interface for 80/443/5173. `make phone` uses `0.0.0.0` |
| `HOST_UID`, `HOST_GID` | your `id -u` / `id -g` | Set by the Makefile. `app` runs as you |

## Commands

Run `make help` for the full list.

```bash
make build                  # build the app image
make up                     # start db + app + webserver, wait until healthy
make down                   # stop containers (volumes are KEPT)
make ps / make logs         # status / follow logs (SERVICE=app to filter)
make shell                  # bash inside app

make setup                  # first time (Phase C onward): .env if missing, deps, key, migrate
make dev                    # Vite + HMR in the foreground (second terminal)
make migrate                # run migrations
make test                   # Pest on SQLite (pgsql group excluded)
make test-pgsql             # Pest --group=pgsql against vocabia_testing
make check                  # quality gate (defined in Phase C)

make artisan cmd="route:list"   # pass-throughs: artisan, composer, npm
make phone                  # expose on the LAN for phone testing
make ca-export              # export the local root certificate
make db-reset               # DESTRUCTIVE: asks you to type 'yes' first
```

Always run Composer, npm and Artisan **inside the container** (through `make`). Prebuilt
native npm packages (esbuild, Rollup, Tailwind 4's engine) are tied to the platform they
were installed on.

There is intentionally no target that deletes volumes. Deleting `pgdata` loses the dev
database. Deleting `caddy_data` creates a new CA, which every phone and browser must then
trust again.

## Trusting the local certificate

Caddy keeps its local root CA (valid for 10 years) in the `caddy_data` volume. It survives
`make down`, `make up` and `make restart`. Export it with:

```bash
make ca-export              # → docker/caddy/export/root.crt (git-ignored; never commit)
```

Install the **root** certificate (`root.crt`), not a site certificate. Only do this on
devices you control, and remove it when you no longer need it.

### Desktop browser

- **Chrome / Chromium (Linux):** Settings → Privacy and security → Security → Manage
  certificates → Custom (or Authorities) → Import `root.crt` → tick "Trust this
  certificate for identifying websites".
- **Firefox:** Settings → Privacy & Security → Certificates → View Certificates →
  Authorities → Import → tick "Trust this CA to identify websites".
- **Command-line tools:** `curl --cacert docker/caddy/export/root.crt https://localhost`

### Phone (same Wi-Fi as this machine)

```bash
make phone      # builds assets (no HMR on phones), binds to the LAN, prints https://<LAN-IP>
make up         # when finished: back to loopback-only
```

The LAN IP is detected automatically. Override it with `make phone LAN_IP=192.168.x.y`.
If the phone can't connect, check that your firewall allows inbound TCP 80 and 443 from
the LAN.

**Why HMR is desktop-only:** Vite's hot-reload address points to `localhost`, which a
phone can't reach. `make phone` therefore builds the assets once and refuses to run while
`make dev` is active.

#### iOS / iPadOS

1. Send `root.crt` to the device (AirDrop, or email it to yourself) and open it.
2. Settings → **Profile Downloaded** → Install, then enter the passcode.
3. Settings → General → About → **Certificate Trust Settings** → turn on full trust for
   "Caddy Local Authority". iOS ignores the certificate for HTTPS until you do this step.
4. To remove it: Settings → General → VPN & Device Management → the profile → Remove.

#### Android

Menu names vary between vendors and Android versions.

1. Copy `root.crt` to the device.
2. Settings → Security (or Security & privacy) → Encryption & credentials →
   **Install a certificate** → **CA certificate** → pick the file.
3. Chrome trusts user-installed CAs. Some other apps do not, and that is expected.
4. To remove it: the same menu → **User credentials** (or Trusted credentials → User).

### Known limitation: Google sign-in on phones

Google OAuth rejects redirect addresses that are raw private IPs, so sign-in won't work
at `https://<LAN-IP>`. Guest browsing and play do work.

**Decided in M1:** test Google sign-in on the desktop only (`https://localhost`), and
test phones as guests. A tunnel or a real domain can be added later if signed-in phone
testing becomes necessary.

### Google OAuth client (one-time setup)

In the Google Cloud Console, create an OAuth client of type **Web application** with:

- Authorized redirect URI: `https://localhost/auth/google/callback`

Put its values in `.env` (never commit them): `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`.
`GOOGLE_REDIRECT_URI` defaults to `${APP_URL}/auth/google/callback`. Tests fake Google,
so they don't need these values.

## Troubleshooting

- **`webserver` won't start:** run `make logs SERVICE=webserver`. Usually the Caddyfile
  failed to parse, or ports 80/443 are taken.
- **Port 5433 is taken:** `DB_FORWARD_PORT=5434 make up`, or set it in `.env`.
- **`vocabia_testing` missing:** the init script only runs on an empty `pgdata` volume.
  Create it by hand:
  `docker compose exec db psql -U vocabia -c 'CREATE DATABASE vocabia_testing'`.
