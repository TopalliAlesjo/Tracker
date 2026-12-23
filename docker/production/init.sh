#!/bin/sh
# Crea .env.production con chiavi e password casuali.
#   sh docker/production/init.sh tracker.azienda.it           HTTPS automatico, porte 80 e 443
#   sh docker/production/init.sh tracker.azienda.it --proxy   dietro un proxy già presente, 127.0.0.1:8080
set -eu
cd "$(dirname "$0")/../.."
DOMAIN="${1:-}"
FILE=.env.production

case "$DOMAIN" in
    '' | -* | *[!A-Za-z0-9.-]*) echo "Uso: sh docker/production/init.sh tracker.azienda.it [--proxy]" >&2; exit 1 ;;
esac
if [ -e "$FILE" ]; then
    echo "$FILE esiste già: non lo tocco (contiene la chiave che protegge i dati)." >&2
    exit 1
fi

if [ "${2:-}" = "--proxy" ]; then
    SITE=':80' HTTP='127.0.0.1:8080' HTTPS='127.0.0.1:8443' TRUSTED='private_ranges'
else
    SITE="$DOMAIN" HTTP='80' HTTPS='443' TRUSTED='127.0.0.1/32'
fi
TOKEN="$(openssl rand -hex 12)"

umask 077
cat > "$FILE" <<END
# Tracker in produzione. Fanne una copia al sicuro: senza APP_KEY i dati cifrati non si leggono più.
APP_KEY=base64:$(openssl rand -base64 32)
APP_URL=https://$DOMAIN
DB_PASSWORD=$(openssl rand -hex 24)
TRACKER_INSTALL_TOKEN=$TOKEN

# Server web
SITE_ADDRESS=$SITE
HTTP_BIND=$HTTP
HTTPS_BIND=$HTTPS
TRUSTED_PROXIES=$TRUSTED

# Pagine servite nello stesso momento: circa 40 MB di RAM l'una, solo quando servono.
PHP_MAX_CHILDREN=8

# Qui puoi aggiungere altre voci di .env.example (SSO, S3, email in entrata...).
END

echo "Creato $FILE. Avvia con:"
echo "  docker compose -f compose.production.yaml --env-file $FILE up -d --build"
echo "Poi apri https://$DOMAIN — codice di installazione: $TOKEN"
