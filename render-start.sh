#!/bin/sh
# Runs every time Render starts the app: prepares the database, then starts the web server.
set -e

# Render generates the key without the prefix Laravel expects.
case "$APP_KEY" in
    base64:*) ;;
    *) export APP_KEY="base64:$APP_KEY" ;;
esac

export APP_URL="${APP_URL:-$RENDER_EXTERNAL_URL}"
export SERVER_NAME=":${PORT:-10000}"
export FRANKENPHP_CONFIG="num_threads 4"

# A new database also gets the departments, leave types and holidays.
if php artisan migrate:status >/dev/null 2>&1; then
    php artisan migrate --force
else
    php artisan migrate --force --seed
fi

# The first administrator. ADMIN_PASSWORD sets the password until the first sign-in.
# Without it, a temporary password is printed once, in this log.
if [ -n "$ADMIN_EMAIL" ]; then
    php artisan hr:create-admin --name="${ADMIN_NAME:-Administrator}" --email="$ADMIN_EMAIL" --password="$ADMIN_PASSWORD" --no-interaction || echo "Administrator not changed. See the line above for the reason."
fi

php artisan config:cache

# Clock-in reminders and automatic clock-out while the app is awake. Waits so the website opens first.
(sleep 90; exec php artisan schedule:work >/dev/null 2>&1) &

exec frankenphp run --config /etc/frankenphp/Caddyfile
