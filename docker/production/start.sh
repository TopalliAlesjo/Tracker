#!/bin/sh
# Avvio del contenitore di produzione: aggiorna il database, prepara le cache e
# tiene accesi server web, PHP, coda e attività programmate.
set -eu
cd /app

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY manca: crea .env.production con docker/production/init.sh" >&2
    exit 1
fi
export PHP_MAX_CHILDREN="${PHP_MAX_CHILDREN:-8}"

mkdir -p storage/app/private storage/app/public storage/logs \
    storage/framework/cache/data storage/framework/sessions storage/framework/views

php artisan tracker:check-config
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan event:cache

FPM=

# Arresto ordinato: ognuno finisce quello che sta facendo (la coda, l'email in corso).
stop() {
    trap '' TERM INT
    # PHP-FPM ha un gruppo di processi suo: va avvisato a parte (QUIT = finisci le pagine in corso).
    [ -z "$FPM" ] || kill -QUIT "$FPM" 2>/dev/null || true
    kill 0
    wait
    exit "$1"
}
trap 'stop 0' TERM INT

# Email e webhook. Riparte ogni ora e dopo ogni cambio di impostazioni.
(
trap 'exit 0' TERM INT
while :; do
    php artisan queue:work --tries=3 --backoff=60 --sleep=3 --max-time=3600 --memory=128 --quiet || true
    sleep 1
done
) &

# Attività programmate: un processo breve al minuto invece di uno sempre in memoria.
while :; do
    php artisan schedule:run --quiet &
    sleep $((60 - $(date +%s) % 60))
done &

php-fpm --nodaemonize &
FPM=$!
caddy run --config /etc/caddy/Caddyfile --adapter caddyfile &
CADDY=$!

# Se cade il server web o PHP il contenitore si ferma, e Docker lo riavvia.
while kill -0 "$FPM" 2>/dev/null && kill -0 "$CADDY" 2>/dev/null; do
    sleep 5 &
    wait $!
done
echo "Un servizio si è fermato: riavvio." >&2
stop 1
