#!/bin/sh
# Production entrypoint: cache config, routes, events and views for this environment
# (they depend on runtime settings, so this can't happen at build time), then run the
# given command (php-fpm, or `php artisan schedule:work` for the scheduler).
set -e

export FPM_MAX_CHILDREN="${FPM_MAX_CHILDREN:-24}"

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY is not set. See docs/development/deployment.md (step 3)." >&2
    exit 1
fi

php artisan optimize --no-interaction

exec "$@"
