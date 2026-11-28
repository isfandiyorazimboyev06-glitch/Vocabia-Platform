# Developer commands. Everything runs inside Docker; see docs/development/docker.md.
# Run `make` (or `make help`) for the list.

COMPOSE := docker compose
EXEC    := $(COMPOSE) exec app

# Build and run the app container as you, so bind-mounted files stay yours.
export HOST_UID ?= $(shell id -u)
export HOST_GID ?= $(shell id -g)

# Detected lazily, only by targets that use it. Override: make phone LAN_IP=192.168.1.50
LAN_IP ?= $(shell ip -4 route get 1.1.1.1 2>/dev/null | grep -oP 'src \K\S+')

# Guard for targets that need the Laravel app (installed in M0 Phase C).
require_laravel = test -f artisan || { echo "No Laravel app yet (artisan missing). It is installed in M0 Phase C."; exit 1; }

.DEFAULT_GOAL := help
.PHONY: help setup build up down restart ps logs shell dev assets phone ca-export \
        artisan composer npm migrate db-reset test test-pgsql check hooks-test \
        prod-deploy prod-build prod-up prod-migrate prod-down prod-logs prod-ps prod-backup

help: ## List available targets
	@grep -hE '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*## "}; {printf "  \033[36m%-12s\033[0m %s\n", $$1, $$2}'

# --- Lifecycle -----------------------------------------------------------------------

setup: build up ## First-time setup: .env (only if missing), dependencies, app key, migrations
	@$(require_laravel)
	@test -f .env || cp .env.example .env
	$(EXEC) composer install
	$(EXEC) npm ci
	@grep -qE '^APP_KEY=.+' .env || $(EXEC) php artisan key:generate
	$(EXEC) php artisan migrate

build: ## Build the app image
	$(COMPOSE) build

up: ## Start all services and wait until healthy (loopback only)
	$(COMPOSE) up -d --wait

down: ## Stop and remove containers (volumes are kept)
	$(COMPOSE) down

restart: down up ## Restart all services

ps: ## Show service status
	$(COMPOSE) ps

logs: ## Follow logs (SERVICE=db|app|webserver to filter)
	$(COMPOSE) logs -f $(SERVICE)

shell: ## Bash shell inside the app container
	$(EXEC) bash

# --- Frontend ------------------------------------------------------------------------

dev: ## Vite dev server with HMR (foreground; Ctrl+C to stop)
	@test -f package.json || { echo "No package.json yet. The frontend arrives in M0 Phase C."; exit 1; }
	$(EXEC) npm run dev

assets: ## Production asset build
	@test -f package.json || { echo "No package.json yet. The frontend arrives in M0 Phase C."; exit 1; }
	$(EXEC) npm run build

phone: ## Expose the site on your LAN for phone testing (built assets, no HMR)
	@test -n "$(LAN_IP)" || { echo "Could not detect your LAN IP. Run: make phone LAN_IP=192.168.x.y"; exit 1; }
	@test ! -f public/hot || { echo "Stop 'make dev' first (public/hot exists, so pages would load assets from the dev server)."; exit 1; }
	@if [ -f package.json ]; then $(EXEC) npm run build; else echo "(No frontend yet; skipping the asset build.)"; fi
	LAN_IP=$(LAN_IP) WEB_BIND=0.0.0.0 $(COMPOSE) up -d --wait webserver
	@echo ""
	@echo "  Open https://$(LAN_IP) on your phone (same Wi-Fi)."
	@echo "  First time? Run 'make ca-export' and trust the certificate. See docs/development/docker.md."
	@echo "  Run 'make up' to go back to loopback-only."

ca-export: ## Copy Caddy's local root certificate to docker/caddy/export/root.crt
	@mkdir -p docker/caddy/export
	$(COMPOSE) cp webserver:/data/caddy/pki/authorities/local/root.crt docker/caddy/export/root.crt
	@echo "Exported docker/caddy/export/root.crt (git-ignored; do not commit)."

# --- Pass-throughs (e.g. make artisan cmd="migrate:status") ----------------------------

artisan: ## Run an Artisan command: make artisan cmd="..."
	@$(require_laravel)
	$(EXEC) php artisan $(cmd)

composer: ## Run a Composer command: make composer cmd="..."
	$(EXEC) composer $(cmd)

npm: ## Run an npm command: make npm cmd="..."
	$(EXEC) npm $(cmd)

# --- Database ------------------------------------------------------------------------

migrate: ## Run database migrations
	@$(require_laravel)
	$(EXEC) php artisan migrate

db-reset: ## DESTRUCTIVE: drop all dev tables and re-migrate with seeds (asks first)
	@$(require_laravel)
	@read -p "This DROPS ALL TABLES in the development database. Type 'yes' to continue: " answer; \
		[ "$$answer" = "yes" ] || { echo "Aborted."; exit 1; }
	$(EXEC) php artisan migrate:fresh --seed

# --- Quality -------------------------------------------------------------------------

test: ## Pest test suite on in-memory SQLite (pgsql group excluded by phpunit.xml)
	@$(require_laravel)
	$(EXEC) composer test

test-pgsql: ## PostgreSQL concurrency tests against the vocabia_testing database
	@$(require_laravel)
	$(COMPOSE) exec -e DB_CONNECTION=pgsql -e DB_HOST=db -e DB_PORT=5432 \
		-e DB_DATABASE=vocabia_testing app vendor/bin/pest --group=pgsql

check: ## Quality gate: Wayfinder, Pint, Larastan, vp check, vue-tsc, Pest (= composer check)
	@$(require_laravel)
	$(EXEC) composer check

hooks-test: ## Test the Claude Code guard hooks (.claude/hooks; needs bash + jq on the host)
	@bash .claude/hooks/tests/run.sh

# --- Production (on the server; docs/development/deployment.md) ------------------------

PROD := docker compose -f compose.prod.yaml

prod-deploy: prod-build prod-migrate prod-up ## Production: build, migrate, then switch to the new version

prod-build: ## Production: build the app and web images
	$(PROD) build

prod-up: ## Production: start or update the stack (after prod-build and prod-migrate)
	$(PROD) up -d

# Runs in a one-off container from the freshly built image, so the database is ready
# before the new code goes live (and on the first deploy, before the site starts).
prod-migrate: ## Production: run database migrations with the built image (a no-op if none)
	$(PROD) run --rm --no-TTY app php artisan migrate --force

prod-down: ## Production: stop the stack (data volumes are kept)
	$(PROD) down

prod-logs: ## Production: follow the logs
	$(PROD) logs -f --tail=100

prod-ps: ## Production: show service status
	$(PROD) ps

prod-backup: ## Production: dump the database to backups/ (private; keeps 14 days)
	@bash docker/prod/backup.sh
