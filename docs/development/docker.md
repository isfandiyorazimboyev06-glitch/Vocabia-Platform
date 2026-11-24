# Local Development with Docker

Status: **Plan** — written in M0 Phase A. Phase B implements it and fills in the sections
marked _Phase B_.

Sources: PRD §2 (Local dev), [Q9](../decisions/open-questions-resolved.md#product-and-ui),
[Q11](../decisions/open-questions-resolved.md#testing-and-infrastructure).

## Services

Docker Compose runs exactly three services (PRD §2):

| Service | Role |
|---|---|
| `db` | PostgreSQL — the local development database |
| `app` | PHP **and** Node in one image: PHP-FPM, Artisan, Composer, and the Vite dev server |
| `webserver` | Caddy — serves the app over HTTPS and proxies to `app` |

Production deployment is not defined yet (PRD §2), so nothing here is a production setup.

### Why PHP and Node share the `app` container

Wayfinder's Vite plugin runs `php artisan wayfinder:generate` whenever routes change. That
needs PHP and Node in the same container, so there is no separate `vite` service. This is
also why the generated Wayfinder files (`resources/js/actions`, `resources/js/routes`,
`resources/js/wayfinder`) are git-ignored: they are generated inside `app`.

### Why Caddy

Caddy issues certificates from its own local certificate authority with no extra tooling
(Q9). HTTPS matters for phone testing because browsers only expose some APIs, such as
`SubtleCrypto`, which casual mode needs for answer hashes (PRD §6), in a secure context.
Plain `http://<lan-ip>` is not a secure context, so testing on a phone without HTTPS
would break casual mode.

## Runtime defaults (Q11)

- Cache and sessions: database-backed.
- Queue: `QUEUE_CONNECTION=sync`. There is no queue worker service.

## Ports, versions and commands

_Phase B._ Image versions follow the PRD rule: the latest stable release at scaffold time,
with no pre-releases. Day-to-day commands will be wrapped in `make` targets.

## Trusting the local certificate on a phone

Caddy keeps its local root CA inside its data volume. Phase B adds a `make` target that
copies the root certificate to `docker/caddy/export/root.crt`. That folder is git-ignored
and the file must never be committed. _Phase B_ fills in the exact command and the LAN
address to open.

Install the **root** certificate (`root.crt`), not a site certificate. Only do this on
devices you control, and remove it when you no longer need it.

### iOS / iPadOS

1. Send `root.crt` to the device (AirDrop, or email it to yourself) and open it.
2. Settings → **Profile Downloaded** → Install, then enter the passcode.
3. Settings → General → About → **Certificate Trust Settings** → turn on full trust for
   the Caddy root. iOS ignores the certificate for HTTPS until you do this step.
4. To remove it: Settings → General → VPN & Device Management → the profile → Remove.

### Android

Menu names vary between vendors and Android versions.

1. Copy `root.crt` to the device.
2. Settings → Security (or Security & privacy) → Encryption & credentials →
   **Install a certificate** → **CA certificate** → pick the file.
3. Chrome trusts user-installed CAs. Some other apps do not, and that is expected.
4. To remove it: the same menu → **User credentials** (or Trusted credentials → User).

### Desktop

On the host machine, Caddy can install its root into the system trust store. Phase B
documents whether to do this inside the container or by importing `root.crt` by hand.
