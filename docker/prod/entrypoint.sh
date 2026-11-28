#!/bin/sh
# Production entrypoint: cache config, routes, events and views for this environment
# (they depend on runtime settings, so this can't happen at build time), then run the
# given command (php-fpm, or `php artisan schedule:work` for the scheduler).
set -e

export FPM_MAX_CHILDREN="${FPM_MAX_CHILDREN:-24}"

# A real key looks like base64:...; the template's placeholder (<base64:...>) would
# start, then fail on every request.
case "$APP_KEY" in
    base64:*'<'* | base64:*'>'* | '') APP_KEY_OK=no ;;
    base64:?*) APP_KEY_OK=yes ;;
    *) APP_KEY_OK=no ;;
esac
if [ "$APP_KEY_OK" != yes ]; then
    echo "APP_KEY is missing or still the placeholder. See docs/development/deployment.md (step 3)." >&2
    exit 1
fi

php artisan optimize --no-interaction

exec "$@"
