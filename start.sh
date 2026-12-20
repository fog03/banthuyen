#!/bin/bash
set -Eeuo pipefail
cd /srv/naval
: "${NF_APP_SEED:?Use New > Blueprint with render.yaml}"
: "${DB_URL:?Render Postgres must be linked via Blueprint}"
: "${REVERB_APP_SECRET:?Missing generated Reverb credential}"
: "${RENDER_EXTERNAL_HOSTNAME:?Missing Render hostname}"

export PORT="${PORT:-10000}"
export APP_NAME="Naval Front" APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr
export APP_URL="https://${RENDER_EXTERNAL_HOSTNAME}" ASSET_URL="https://${RENDER_EXTERNAL_HOSTNAME}"
APP_KEY="$(php -r 'echo "base64:".base64_encode(hash("sha256",getenv("NF_APP_SEED"),true));')"
export APP_KEY
unset NF_APP_SEED
export DB_CONNECTION=pgsql CACHE_STORE=file SESSION_DRIVER=file SESSION_SECURE_COOKIE=true
export QUEUE_CONNECTION=sync BROADCAST_CONNECTION=reverb
export REVERB_APP_ID=naval REVERB_APP_KEY=navalfront
export REVERB_SERVER_HOST=127.0.0.1 REVERB_SERVER_PORT=8091
export REVERB_HOST=127.0.0.1 REVERB_PORT=8091 REVERB_SCHEME=http
export REVERB_ORIGINS="$RENDER_EXTERNAL_HOSTNAME" REVERB_APP_ACCEPT_CLIENT_EVENTS_FROM=none WS_PUBLIC_PORT=443
envsubst '$PORT' < nginx.conf.template >/tmp/naval-nginx.conf
nginx -e stderr -t -c /tmp/naval-nginx.conf
# A free service has no separate pre-deploy step or persistent local disk.
php artisan migrate --force --seed --no-interaction
php artisan view:cache
children=()
stop_children() {
    trap - EXIT TERM INT
    for child in "${children[@]}"; do kill -TERM "$child" 2>/dev/null || true; done
    wait || true
}
trap stop_children EXIT
trap 'exit 0' TERM INT
php-fpm -F -O -y /srv/naval/fpm.conf & children+=("$!")
php artisan reverb:start & children+=("$!")
php artisan fleet:clock & children+=("$!")
nginx -e stderr -c /tmp/naval-nginx.conf -g 'daemon off;' & children+=("$!")
echo "Naval Front started on port $PORT"
wait -n || true
echo "One required service stopped. Restarting the container." >&2
exit 1
