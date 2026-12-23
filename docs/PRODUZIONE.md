# Tracker in produzione

Due strade: [con Docker](#con-docker) (consigliata, è tutto già pronto) oppure
[senza Docker](#senza-docker), installando le dipendenze elencate sotto.

## Con Docker

Servono Docker con Compose v2, un dominio che punta al server e le porte 80 e 443
libere.

```sh
sh docker/production/init.sh tracker.azienda.it
docker compose -f compose.production.yaml --env-file .env.production up -d --build
```

Il primo comando crea `.env.production` con chiavi e password casuali e mostra il
codice di installazione. Poi apri `https://tracker.azienda.it`: parte
l'installazione guidata. Il certificato HTTPS si ottiene e si rinnova da solo.

**C'è già un proxy** (Nginx, Traefik…) che gestisce HTTPS? Aggiungi `--proxy` al
primo comando: Tracker risponde solo su `127.0.0.1:8080`. Il proxy deve inoltrare
`Host`, `X-Forwarded-For` e `X-Forwarded-Proto`.

### Che cosa c'è dentro

| Contenitore | Contenuto |
|---|---|
| `app` | Caddy (web e HTTPS), PHP-FPM 8.5, coda delle email, attività programmate |
| `db` | MySQL 8.4 configurato per usare poca memoria |

L'immagine contiene il codice già ottimizzato: niente strumenti di sviluppo,
OPcache senza ricontrollo dei file, configurazione, rotte e viste in cache, CSS e
JavaScript già compressi. Non gira come root.

Per regolare la memoria:

- `PHP_MAX_CHILDREN` in `.env.production`: pagine servite nello stesso momento.
- `innodb_buffer_pool_size` in `docker/production/mysql.cnf`: con molti dati e RAM
  libera, alzarlo è ciò che velocizza di più.

### Aggiornare

Fai un backup, scarica la nuova versione e ripeti il comando `up -d --build`: il
database si aggiorna all'avvio.

### Backup

Tre cose, tutte necessarie: database, allegati e `.env.production` (senza
`APP_KEY` i dati cifrati non si leggono più).

```sh
docker compose -f compose.production.yaml --env-file .env.production exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysqldump --single-transaction --no-tablespaces -utracker tracker' | gzip > tracker-db.sql.gz
docker compose -f compose.production.yaml --env-file .env.production exec -T app tar -cz -C /app/storage app > tracker-allegati.tar.gz
```

## Senza Docker

### Dipendenze

| Che cosa | Versione | Note |
|---|---|---|
| PHP (FPM e riga di comando) | **8.5** o successiva 8.x | provato con 8.5.14 |
| MySQL | **8.4** LTS | provato con 8.4.13 |
| Composer | **2.x** | solo per installare e aggiornare |
| Server web | Nginx, Apache 2.4 o Caddy 2 | radice del sito: `public/` |
| systemd o Supervisor | qualsiasi | tiene accesa la coda |
| cron | qualsiasi | attività programmate |

Node.js e Redis non servono.

**Estensioni PHP** da installare: `pdo_mysql`, `intl`, `zip`, `mbstring`, `curl`,
`dom`, `simplexml`, `xmlreader`, `xmlwriter`, `opcache`. `pcntl` è consigliata: la coda
finisce il lavoro in corso prima di fermarsi. Di norma sono già comprese in PHP:
`ctype`, `fileinfo`, `filter`, `hash`, `iconv`, `json`, `openssl`, `pcre`,
`session`, `tokenizer`.

**Librerie PHP**: le installa Composer con le versioni esatte di `composer.lock`.
Le principali:

| Pacchetto | Versione |
|---|---|
| laravel/framework | 13.49.0 |
| livewire/livewire | 4.4.13 |
| laravel/sanctum | 4.3.3 |
| laravel/mcp | 1.4.0 |
| laravel/tinker | 3.0.2 |
| league/flysystem-aws-s3-v3 | 3.35.3 |
| bacon/bacon-qr-code | 3.1.1 |
| zbateson/mail-mime-parser | 4.0.9 |

### Installazione

Con il codice in `/var/www/tracker` e un database vuoto:

```sh
composer install --no-dev --classmap-authoritative
cp .env.example .env
php artisan key:generate
```

Nel `.env`:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://tracker.azienda.it
LOG_LEVEL=warning
SESSION_SECURE_COOKIE=true
DB_HOST=127.0.0.1
DB_DATABASE=tracker
DB_USERNAME=tracker
DB_PASSWORD=...
TRACKER_INSTALL_TOKEN=un-codice-a-scelta
```

Poi, qui e **dopo ogni aggiornamento o modifica al `.env`**:

```sh
php artisan tracker:check-config
php artisan migrate --force
php artisan optimize
php artisan queue:restart
sudo systemctl reload php8.5-fpm
```

`storage/` e `bootstrap/cache/` devono essere scrivibili dall'utente del server web.

### PHP

Usa gli stessi valori di produzione dell'immagine Docker: copia
[`docker/production/php.ini`](../docker/production/php.ini) tra i file di
configurazione di PHP-FPM. Con `opcache.validate_timestamps = 0` il `reload`
qui sopra è obbligatorio a ogni aggiornamento. Per MySQL con poca RAM:
[`docker/production/mysql.cnf`](../docker/production/mysql.cnf).

### Nginx

```nginx
server {
    listen 443 ssl;
    http2 on;
    server_name tracker.azienda.it;
    root /var/www/tracker/public;
    index index.php;
    client_max_body_size 12m;

    ssl_certificate     /etc/letsencrypt/live/tracker.azienda.it/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/tracker.azienda.it/privkey.pem;

    gzip on;
    gzip_types text/css application/javascript application/json image/svg+xml;

    location / { try_files $uri /index.php?$query_string; }
    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
    }
    location ~ /\. { deny all; }
}
```

### Coda e attività programmate

`/etc/systemd/system/tracker-worker.service`:

```ini
[Unit]
Description=Coda di Tracker
After=network.target mysql.service

[Service]
User=www-data
WorkingDirectory=/var/www/tracker
ExecStart=/usr/bin/php artisan queue:work --tries=3 --backoff=60 --max-time=3600 --memory=128
Restart=always

[Install]
WantedBy=multi-user.target
```

```sh
sudo systemctl enable --now tracker-worker
```

Cron dell'utente `www-data`:

```cron
* * * * * cd /var/www/tracker && php artisan schedule:run >/dev/null 2>&1
```

Alla fine **Gestisci → Stato del sistema** dice se manca qualcosa.
