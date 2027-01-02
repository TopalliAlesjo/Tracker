[![Tracker in breve: clicca per guardare il video](docs/video/tracker-anteprima.gif)](docs/video/tracker-presentazione.mp4)

**▶ [Guarda il video di presentazione](docs/video/tracker-presentazione.mp4)** (1 minuto e
mezzo) · **[Tutorial passo per passo](docs/video/tracker-demo.mp4)** (3 minuti e mezzo).
Senza audio, con dati inventati.

[![Read in English](https://img.shields.io/badge/Read_in-English-2f6fed?style=for-the-badge)](README.md)

# Tracker

Ticket tracker configurabile per segnalare, assegnare e seguire le anomalie:
progetti, clienti, stati e permessi li decidi tu. Laravel 13, PHP 8.5,
Livewire 4, MySQL.

Stato attuale: tutte le pagine d'uso quotidiano (la mia vista,
elenco con filtri, dettaglio, segnalazione, modifica, cambio stato, recap,
sommario, changelog, roadmap, account, Gestisci), notifiche email, utenti e
progetti con accessi per cliente, import da un altro tracker, API REST,
installazione guidata, gestione di stati e workflow, accesso AI via MCP.
Avanzamento in [docs/AVANZAMENTO.md](docs/AVANZAMENTO.md), differenze dal
vecchio tracker in [docs/DIFFERENZE.md](docs/DIFFERENZE.md).

## Installazione

| Dove | Che cosa serve | Guida |
|---|---|---|
| Sul tuo computer, per provarlo o svilupparlo | Docker con Compose v2 | [In locale](#in-locale) |
| Su un server, con Docker (consigliata) | Docker con Compose v2, un dominio, porte 80 e 443 libere | [In produzione con Docker](#in-produzione-con-docker) |
| Su un server, senza Docker | PHP 8.5, MySQL 8.4, Composer 2, un server web | [In produzione senza Docker](#in-produzione-senza-docker) |

In tutti i casi si parte scaricando il codice:

```sh
git clone https://github.com/TopalliAlesjo/Tracker.git
cd Tracker
```

### In locale

```sh
cp .env.example .env
docker compose up -d --build   # app, database, worker (email in coda) e scheduler
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose restart worker scheduler
```

Poi apri http://localhost:8092: parte l'[installazione guidata](#installazione-guidata).

### In produzione con Docker

Il dominio deve già puntare al server. Al posto di `tracker.azienda.it` scrivi il tuo:

```sh
sh docker/production/init.sh tracker.azienda.it
docker compose -f compose.production.yaml --env-file .env.production up -d --build
```

1. Il primo comando crea `.env.production` con chiavi e password casuali e mostra
   il **codice di installazione**: tienilo da parte.
2. Il secondo costruisce e avvia tutto. Il certificato HTTPS si ottiene e si
   rinnova da solo.
3. Apri `https://tracker.azienda.it`, inserisci il codice e segui
   l'[installazione guidata](#installazione-guidata).

Se HTTPS lo gestisce già un proxy (Nginx, Traefik…), aggiungi `--proxy` al primo
comando. **Conserva una copia di `.env.production`** in un posto sicuro e non
caricarlo mai su Git: senza `APP_KEY` i dati cifrati non si leggono più.

Memoria, backup e proxy: [docs/PRODUZIONE.md](docs/PRODUZIONE.md#con-docker).

### In produzione senza Docker

Con PHP 8.5 e le sue estensioni, MySQL 8.4, Composer 2 e un database vuoto:

```sh
composer install --no-dev --classmap-authoritative
cp .env.example .env
php artisan key:generate
```

Compila il `.env` (indirizzo, database, `APP_ENV=production`, `APP_DEBUG=false`,
`TRACKER_INSTALL_TOKEN`), poi:

```sh
php artisan tracker:check-config
php artisan migrate --force
php artisan optimize
```

Restano da configurare il server web (radice del sito: `public/`), la coda e il
cron. Estensioni, versioni ed esempi pronti per Nginx, systemd e cron:
[docs/PRODUZIONE.md](docs/PRODUZIONE.md#senza-docker).

### Aggiornare

Prima fai un [backup](docs/PRODUZIONE.md#backup), poi:

```sh
git pull
docker compose -f compose.production.yaml --env-file .env.production up -d --build
```

Senza Docker, dopo `git pull` ripeti `composer install` e i comandi elencati in
[docs/PRODUZIONE.md](docs/PRODUZIONE.md#installazione).

### Se qualcosa non va

| Problema | Che cosa fare |
|---|---|
| La pagina non si apre | `docker compose ps` e `docker compose logs app`; al primo avvio il database impiega qualche decina di secondi |
| Errore 500 subito dopo l'avvio in locale | mancano `composer install` o `key:generate` |
| La porta 8092 è occupata | cambia `8092:80` in `compose.yaml` e `APP_URL` nel `.env` |
| Le email non partono | **Gestisci → Stato del sistema** dice se sono fermi coda o scheduler |
| Un indirizzo sbagliato impedisce di entrare | `TRACKER_SETTINGS_FROM_ENV=true` nel `.env` |

## Installazione guidata

Finché non è completa ogni pagina porta a `/install`; dopo, l'indirizzo non
esiste più. Se il server è raggiungibile da internet imposta prima
`TRACKER_INSTALL_TOKEN` nel `.env`: senza quel codice nessuno può installare al
posto tuo.

1. **Server**: requisiti e database; avvisa se lo scheduler è fermo o se
   l'ambiente non è di produzione.
2. **Indirizzo**: indirizzo pubblico e fuso orario (il nome è sempre «Tracker»).
3. **Amministratore**.
4. **Email**: spente finché non si accende «Tracker invia email»; allora chiede il
   server SMTP (o usa quello del `.env`), prova a collegarsi prima di proseguire e
   può mandare un'email di prova.
5. **Dati**: primo progetto con le categorie, oppure **import dal vecchio tracker**.
6. **Stati**, con la corrispondenza con quelli del vecchio tracker se si importa.
7. **Importazione** (solo dal vecchio tracker): la esegue lo scheduler; Tracker si apre
   quando ha finito.

I valori dei passi 2 e 4 stanno nel database (la password SMTP cifrata con
`APP_KEY`), valgono più del `.env` e si cambiano da **Gestisci → Impostazioni**
(`/admin/settings`, permesso `config.set`). Se un indirizzo sbagliato impedisce
di entrare: `TRACKER_SETTINGS_FROM_ENV=true` nel `.env` li fa ignorare.

L'amministratore è quello che scegli durante l'installazione. Per avere progetti,
anomalie e un utente per ogni ruolo (`demo.manager`, `demo.developer`,
`demo.reporter`…), solo in sviluppo:
`docker compose exec app php artisan db:seed --class=DemoSeeder`. La password dei
nuovi utenti di prova è scritta in `database/seeders/DemoSeeder.php`; quelli già
presenti tengono la loro.

## Gestione degli stati

**Gestisci → Stati e workflow** (`/admin/statuses`), per i ruoli con il permesso
`statuses.manage` (di default solo `administrator`). Quattro viste:

- **Stati**: elenco ordinabile e scheda di ogni stato con nome per lingua,
  colore, significato (aperto, risolto, chiuso), stato iniziale, attivo, da dove
  ci si arriva, dove si può passare e quali ruoli possono impostarlo.
- **Mappa**: il percorso delle anomalie da uno stato all'altro.
- **Prova**: scelti un ruolo e uno stato di partenza, dice dove si può passare e
  che cosa manca per gli altri. Vale anche per le modifiche non salvate.
- **Tabella completa**: la matrice «da → a» e i ruoli, tutto insieme.

Le modifiche restano in sospeso finché non si preme «Salva»; «Annulla modifiche»
le scarta. Il colore del testo nei badge (nero o bianco) viene scelto
automaticamente per il contrasto.

Regole che bloccano il salvataggio: un solo stato iniziale (attivo e di tipo
aperto), almeno uno stato chiuso attivo, chiavi e nomi univoci, colori validi,
ruoli esistenti, nessuna transizione verso se stessi. Avvisi che non bloccano:
stati irraggiungibili dallo stato iniziale, stati senza uscita, stati che nessun
ruolo può impostare.

Se due amministratori modificano insieme, il secondo salvataggio viene rifiutato
e la pagina propone di caricare la versione aggiornata.

## Accesso AI (MCP)

Tracker espone un server [MCP](https://modelcontextprotocol.io) su `/mcp`
(trasporto HTTP), così un assistente AI (Claude Code, Claude Desktop, Codex,
Cursor…) può usarlo come strumento.

- **Token** (nelle pagine «chiavi»): ogni utente li crea e li revoca da **Assistenti AI**
  (`/account/ai`). Il token si vede una sola volta; nel database resta solo
  l'hash. Ha sempre una scadenza (durate in `config/tracker/mcp.php`).
- **Autenticazione**: solo header `Authorization: Bearer <token>`. La sessione
  del browser non vale sull'endpoint MCP.
- **Cambio password** (anche recupero o reset dell'amministratore): tutte le
  chiavi dell'utente vengono revocate, vanno create di nuovo.
- **Permessi**: l'AI agisce come l'utente proprietario del token e passa dagli
  stessi controlli dell'interfaccia. Serve il permesso `mcp.use` nel ruolo (di
  default sviluppatore, manager, amministratore): se viene tolto, i token
  esistenti smettono di funzionare subito.
- **Limiti**: 120 richieste al minuto per utente (`requests_per_minute`).
  I token scaduti da più di una settimana vengono eliminati ogni giorno dallo
  scheduler (`php artisan schedule:run` da cron).
- **Disattivazione**: `TRACKER_MCP_ENABLED=false` nel `.env`.

Collegamento da Claude Code (la pagina Assistenti AI mostra il comando già pronto):

```sh
claude mcp add --transport http --scope user tracker https://tracker.example/mcp --header "Authorization: Bearer <token>"
```

Strumenti disponibili (`app/Mcp/Tools`, ognuno si può spegnere da Gestisci → AI e MCP):

| Strumento | Tipo | Cosa fa |
|---|---|---|
| `current-user` | lettura | Utente, ruolo e permessi per conto di cui lavora l'AI |
| `list-projects` | lettura | Progetti visibili con codice, categorie, versioni e cosa può fare l'utente |
| `list-statuses` | lettura | Stati, colori, transizioni e stati raggiungibili dall'utente |
| `list-users` | lettura | Utenti di un progetto (di default gli assegnabili) |
| `search-tickets` | lettura | Ricerca con i filtri dell'elenco (stato, assegnatario, testo, priorità, etichetta, date, ritardo), paginata |
| `get-ticket` | lettura | Ticket completo: campi, note visibili, allegati, relazioni, `you_can`, cronologia a richiesta |
| `tracker-summary` | lettura | Numeri per stato, priorità, assegnatario, ritardi, aperti negli ultimi 7/30 giorni |
| `read-attachment` | lettura | Allegati di testo e codice come testo, immagini come immagine |
| `get-note-versions` | lettura | Tutte le versioni del testo di una nota (per vedere o ripristinare) |
| `create-ticket` | modifica | Nuovo ticket (categoria, priorità, gravità, etichette, assegnatario, scadenza…) |
| `update-ticket` | modifica | Modifica i campi; dice quali campi l'utente non può toccare |
| `change-status` | modifica | Cambio di stato con workflow, motivazione e nota |
| `assign-ticket` | modifica | Assegna (anche "me") o toglie l'assegnazione |
| `add-note` / `update-note` | modifica | Note pubbliche o private, tempo impiegato; le versioni restano |
| `manage-tags` | modifica | Aggiunge o toglie etichette |
| `link-tickets` | modifica | Collega o scollega (in relazione, duplicato, madre/figlia) |
| `watch-ticket` | modifica | Segue o smette di seguire un ticket |
| `add-attachment` | modifica | Allega testo o file base64 con le regole dei caricamenti |

**Assistenti AI** (`/account/ai`, nel menu di chi ha `mcp.use`) guida in quattro
passi: programma (Claude Code, Claude Desktop, Cursor, VS Code, Codex, Gemini CLI
o altro), chiave, configurazione da copiare con la chiave già inserita, verifica
dal vivo del primo collegamento. Le istruzioni stanno in
`app/Support/Mcp/ConnectionGuide.php`: per un altro programma basta aggiungerlo lì.

**Gestisci → AI e MCP** (`/admin/mcp`, permesso `mcp.manage`, solo amministratore):
interruttore generale e quattro viste. Collegare (la stessa guida), Strumenti
(attivi o spenti, con chiamate ed errori degli ultimi 7 giorni), Chiavi (di tutti
gli utenti, con revoca) e Registro chiamate (mai argomenti o risposte).
L'interruttore riguarda solo il server MCP: l'API REST resta attiva finché le
chiavi non sono revocate.

## Situazione ticket

`/situation`, per chi ha `recap.view` (manager e amministratore), solo sui progetti
in cui ha quel permesso. Divide i ticket aperti in quattro livelli:

- **Da sbloccare subito**: urgenti o immediati, fermi oltre la soglia o scaduti;
- **Richiedono attenzione**: altri urgenti, scaduti, importanti fermi;
- **Da tenere d'occhio**: fermi, oppure importanti senza assegnatario;
- **In regola**: il resto, visibile aprendo «Aperti in tutto».

A pari urgenza viene prima chi aspetta solo il rilascio, poi gravità e giorni di
attesa. Soglie, stati di rilascio e testi in `config/tracker/dashboard.php`; la
regola è in `app/Support/Tickets/Situation.php`.

## API REST

Sotto `/api/rest` c'è l'API REST per anomalie e progetti, compatibile con quella
del vecchio tracker: i client esistenti funzionano cambiando l'indirizzo base.

| Metodo e percorso | Cosa fa |
|---|---|
| `GET users/me` | Utente del token, livello di accesso, progetti visibili |
| `GET projects`, `GET projects/{id}` | Progetti visibili con categorie, versioni e campi personalizzati leggibili |
| `GET issues?page_size=&page=&project_id[]=&search=&filter_id=` | Elenco e ricerca (chiuse escluse); `filter_id`: `assigned`, `reported`, `monitored`, `unassigned` |
| `GET issues/{id}` | Anomalia con note, allegati, relazioni, etichette e campi personalizzati visibili |
| `POST issues` | Nuova anomalia: `summary`, `description`, `project`, `category`, `handler`, `priority`, `severity`, `view_state`, `custom_fields`, `tags`, `files`… come `{"id": …}` o `{"name": …}` |
| `PATCH issues/{id}` | Modifica dei soli campi inviati, anche `status`, `handler`, `resolution`, `custom_fields` |
| `DELETE issues/{id}` | Elimina l'anomalia (`tickets.delete`) |
| `POST issues/{id}/tags`, `DELETE issues/{id}/tags/{tag_id}` | Etichette per nome o id |
| `POST issues/{id}/relationships`, `DELETE issues/{id}/relationships/{id}` | Relazioni: `{"issue": {"id": 5}, "type": {"name": "related-to"}}` |
| `POST issues/{id}/monitors` | Osservatori: `{"users": [{"name": "mario"}]}`, senza utenti chi chiama |
| `POST issues/{id}/notes` | Nota: `{"text": "…", "view_state": {"name": "private"}}`, file opzionali |
| `POST issues/{id}/files` | Allegati: `{"files": [{"name": "log.txt", "content": "<base64>"}]}` |
| `GET issues/{id}/files[/{file_id}]` | Allegati con contenuto in base64 |

- **Token**: gli stessi di «Assistenti AI», nell'header `Authorization: <token>`
  (come il vecchio tracker) oppure `Authorization: Bearer <token>`. Stesso permesso
  `mcp.use` e stesso limite di richieste dell'MCP.
- Risposte nel formato del vecchio tracker (`name` inglese, `label` nella lingua predefinita); ogni
  chiamata ha i permessi dell'utente e passa da `TicketService`.
- Codice: `app/Http/Controllers/Api/RestController.php`,
  `app/Support/Api/RestJson.php`, rotte in `routes/api.php`, test in
  `tests/Feature/RestApiTest.php`.

Per aggiungere uno strumento MCP: una classe in `app/Mcp/Tools` (vedi quelle
esistenti), registrata in `app/Mcp/TrackerServer.php`, con un test in
`tests/Feature/McpToolsTest.php`. Gli strumenti estendono `TrackerTool` e
passano da `TicketService`, `Workflow` e `ProjectPermissions`, mai controlli
propri; le risposte dei ticket usano `App\Mcp\Support\TicketPresenter`.

## Anomalie

Pagine e comportamento:

- **La mia vista** (`/`): i riquadri di `my_view_page.php` (assegnate a me,
  non assegnate, segnalate da me, risolte, modificate di recente, che seguo),
  più la timeline.
- **Visualizza anomalie** (`/tickets`): il filtro del vecchio tracker (`IssueFilter`),
  ricerca, ordinamento per colonna, filtri salvati e condivisi
  (`/tickets/filters`), link permanente, azioni di gruppo, stampa, esportazione
  CSV/Excel, colonne scelte in Account → Gestisci colonne.
- **Dettaglio** (`/tickets/{id}`): campi, note pubbliche/private, allegati con
  Dropzone, relazioni, osservatori, etichette, cronologia; pulsanti di
  modifica, assegnazione, cambio stato, segui, primo piano, sposta/copia,
  promemoria.
- **Segnala**, **Modifica**, **Cambio stato** con le pagine del vecchio tracker.
- **Recap** (`/recap`, permesso `recap.view`): anomalie in attesa, ordinate per
  giorni nello stato (dalla cronologia).
- **Sommario** (`/summary`), **Changelog** e **Roadmap**.
- Gli indirizzi del vecchio tracker (`view.php?id=12`, `my_view_page.php`…) vengono
  reindirizzati alle pagine corrispondenti.

Tutte le modifiche passano da `App\Support\Tickets\TicketService` (permessi,
cronologia, notifiche); chi vede cosa lo decide solo
`App\Support\Projects\ProjectPermissions`; filtro, colonne e azioni di gruppo
sono in `app/Support/Tickets/`.

## Notifiche

Email e **campanella** nella barra in alto per: menzioni, assegnazioni (anche
come collaboratore), nuove note e cambi di stato sui ticket seguiti, modifiche
ai campi, nuovi ticket nei propri progetti, ticket assegnati fermi da troppo
tempo. Ognuno sceglie in **Account → Preferenze** «subito», «riepilogo
giornaliero», «solo in Tracker» (campanella) o «mai» (valori iniziali in
`config/tracker/notifications.php`). Le email partono in coda: serve il
worker (`php artisan queue:work`, servizio `worker` in Docker) e lo scheduler
per il riepilogo (`schedule:run` da cron, servizio `scheduler`). Non si avvisa
chi ha fatto la modifica, gli utenti disattivati né chi non può vedere il
ticket o la nota privata. `TRACKER_NOTIFICATIONS=false` le spegne.

## Sicurezza degli accessi

- **Nuovi utenti**: di default ricevono un **invito via email** per scegliere
  la password (link valido 72 ore). In alternativa password generata o
  scritta dall'amministratore: va cambiata al primo accesso.
- **Password dimenticata** dalla pagina di accesso (link valido 60 minuti; la
  risposta non rivela se l'email esiste).
- **Account**: nome, email, password (chiude le altre sessioni e revoca le
  chiavi AI/API);
  **Preferenze**: notifiche, fuso orario, lingua, aggiornamento.
- **Verifica in due passaggi** (TOTP: Google/Microsoft Authenticator,
  1Password…) da **Account → Verifica in due passaggi**, con 8 codici di
  recupero. Obbligatoria per i ruoli in `two_factor_required_roles`
  (`config/tracker/users.php`); l'amministratore la azzera dalla scheda utente.
- **Accesso singolo OpenID Connect** (Entra ID, Google, Keycloak, Okta…) con
  `TRACKER_SSO_*` (`config/tracker/sso.php`): entra solo chi ha già un account
  attivo con la stessa email, verificata dal provider (Entra ID non lo dice:
  `TRACKER_SSO_TRUST_EMAIL=true` solo con un tenant aziendale singolo). Al primo
  accesso l'account si lega all'identità del provider.
- **Verifica in due passaggi**: dopo 5 codici errati si torna alla password,
  dopo 20 in un giorno il codice è bloccato fino al giorno dopo.
- **Content-Security-Policy**: script solo da Tracker con nonce, nessuna
  risorsa esterna; immagini nei testi solo se allegati di Tracker.
- **Registro attività** (Gestisci, permesso `audit.view`): utenti
  creati/modificati/disattivati, accessi ai progetti (prima/dopo), password,
  inviti, progetti, categorie, versioni, stati, campi, etichette, webhook,
  accesso AI, aspetto, ticket eliminati, accessi falliti. Le righe sono frasi
  leggibili, filtrabili per argomento, persona e periodo.

Le email sono in HTML (con versione testo e logo incorporato, nessuna risorsa
esterna): cornice in `resources/views/components/mail`, contenuti in
`resources/views/mail`. Usano il server scelto in Gestisci → Impostazioni o, se non c'è, la
configurazione `MAIL_*` del `.env` (in sviluppo
`MAIL_MAILER=log`: finiscono in `storage/logs/laravel.log`).

## Import dal vecchio tracker

Il modo più semplice è il passo «Dati» dell'installazione guidata: basta un
utente MySQL con il solo SELECT. Riconosce da solo il prefisso delle tabelle,
mostra quanto ha trovato, propone gli stati (quelli personali vengono aggiunti,
con il nome e il colore se il vecchio tracker li ha nel database) e copia in secondo piano
con `tracker:import-pending`, avviato dallo scheduler ogni minuto. Se si ferma,
l'amministratore corregge e riprova dalla stessa pagina, senza duplicati. La
password del vecchio tracker è salvata cifrata e cancellata alla fine. Il resoconto
resta in Gestisci → Stato. L'amministratore creato nell'installazione mantiene
email, password e ruolo anche se nel vecchio tracker ha lo stesso nome utente o email.

Dopo l'installazione, o per più controllo, da riga di comando:

```sh
# nel .env: LEGACY_DB_HOST, LEGACY_DB_DATABASE, LEGACY_DB_USERNAME, LEGACY_DB_PASSWORD
php artisan tracker:import --dry-run      # controlla e conta, non scrive
php artisan tracker:import --files=/percorso/allegati
```

- Legge soltanto dal vecchio tracker (meglio un utente MySQL con il solo SELECT).
- Prima controlla che ogni stato usato abbia un `legacy_id` in Tracker.
- **Ticket, note, allegati e relazioni mantengono lo stesso numero**: `#123`
  e `~456` nei testi continuano a funzionare.
- Utenti: ruolo dal livello di accesso (`legacy_level` in `roles.php`),
  disattivati restano disattivati, **la password del vecchio tracker resta valida** (al
  primo accesso l'MD5 diventa bcrypt). Email vuote o doppie diventano
  `nome.id@import.invalid` (segnalate a fine import).
- Accessi: chi da sviluppatore in su vedeva tutti i progetti diventa interno;
  gli altri ricevono i progetti pubblici e quelli privati in cui erano
  iscritti, con il ruolo di progetto e le note private se il ruolo le vede.
- Allegati salvati nel database o su disco (`--files`); quelli non trovati
  sono elencati. Importati anche sottoprogetti, stato e visibilità dei
  progetti, dettagli delle versioni, campi enumerati delle anomalie,
  osservatori, etichette e campi personalizzati (con valori e cronologia).
- Usare sempre una **copia locale** del database del vecchio tracker, mai quello di
  produzione.
- Si può rieseguire: aggiorna quanto già importato e riscrive la cronologia
  dei ticket importati. Va quindi completato **prima** di usare Tracker in
  produzione.

## Utenti e progetti

**Gestisci → Utenti** (`/admin/users`, permesso `users.manage`) e
**Progetti** (`/admin/projects`, permesso `projects.manage`), di default solo
per l'amministratore. Prima di aprirle viene richiesta di nuovo la password
(come la riautenticazione del vecchio tracker).

- **Nuovo cliente / Nuovo interno**: il tipo precompila ruolo e accesso
  (`config/tracker/users.php`). Il nome utente viene proposto dal nome. Se la
  password resta vuota ne viene generata una, mostrata una sola volta.
- **Interno**: vede tutti i progetti attivi; le note private dipendono dal ruolo
  (permesso `notes.private`, di default sviluppatore e manager).
- **Cliente**: vede solo i progetti spuntati nella sua scheda. Per ognuno:
  *Ruolo nel progetto* (se diverso dal suo),
  *Note private* (le vede o no), *Solo i suoi ticket* (solo quelli che ha
  segnalato), *Versione* (vede solo i ticket con quella versione, versione
  obiettivo o risolto in). **Copia accessi da…** riprende progetti e limiti di
  un altro utente. Progetti, versioni e categorie: Gestisci → Progetti.
- **Utenza attiva**: togliendola l'utente non accede più e perde subito la
  sessione e l'accesso MCP. «Genera nuova password» chiude le sessioni aperte
  e revoca le chiavi AI/API.

Le regole stanno solo in `App\Support\Projects\ProjectPermissions`: ticket e
note dovranno usare quella classe, non controlli propri.

## Menzioni nelle note

`<x-mention-textarea wire:model="testo" :project="$ticket->project_id" />` è
un'area di testo che, scrivendo `@`, suggerisce gli utenti attivi il cui nome
utente o una parola del nome inizia con quanto scritto (`@a` → `@anna`,
`@andrea`…), prima per nome utente. Frecce per scegliere, Invio o Tab per
inserire, Esc per chiudere. Con `project` si suggerisce solo chi vede quel
progetto; un cliente vede comunque solo chi lavora sui suoi progetti.
Funziona con `wire:model` nei componenti Livewire o con `name` nei moduli normali (usa Alpine). Codice in `public/js/mentions.js`,
dati da `GET /mentions/users?q=…&project=…`.

## Formattazione dei testi

Descrizioni e note usano la stessa sintassi del vecchio tracker (Markdown attivo), così i testi importati si vedono come prima:
`**grassetto**`, `*corsivo*`, `~~barrato~~`, `` `codice` ``, blocchi ```` ``` ````,
elenchi, tabelle, citazioni, titoli (`# Titolo`, con lo spazio). Un a capo
singolo va a capo. `#123` diventa un link al ticket, `~456` alla nota,
`@utente` viene evidenziato se l'utente esiste. Indirizzi web ed email diventano
link. L'HTML scritto a mano è mostrato come testo, tranne `<b>`, `<i>`, `<u>`,
`<em>`, `<strong>`, `<br>`, `<p>`, `<pre>`, elenchi (senza attributi).

Nelle viste: `<x-formatted :text="$nota->testo" />`, oppure
`<x-formatted inline :text="$ticket->riassunto" />` per i testi su una riga.
Codice in `app/Support/Formatting/TextFormatter.php`, opzioni in
`config/tracker/formatting.php`.

## Funzioni oltre il vecchio tracker

- **Campi personalizzati** (Gestisci → Campi personalizzati): 11 tipi, soglie
  di lettura/scrittura per ruolo, visibili/obbligatori per segnalazione,
  modifica, risoluzione e chiusura; colonne `custom_nome`, API e import.
- **Segnalazione**: anomalie simili mentre si scrive il riassunto, bozza salvata
  nel browser, scadenza automatica per priorità (`due_hours_by_priority`).
- **Anomalia**: voti «+1», collaboratori oltre all'assegnatario, codice
  leggibile `PRJ-120` (codice nel progetto), tempo impiegato sulle note con
  resoconto (menu «Tempo impiegato»), testi predefiniti per le note (Account).
- **Elenco**: modifica rapida (priorità, «assegna a me», stato) dal menu
  accanto alla matita, scorciatoie da tastiera (`?` per l'elenco).
- **Ricerca globale**: nel riquadro «Anomalia #» un numero o `PRJ-120` apre
  l'anomalia, qualunque altro testo cerca in anomalie, note e allegati.
- **La mia vista**: riquadri «Collaboro» e «Ferme da più di N giorni»; quali
  mostrare e in che ordine si sceglie in Preferenze.
- **Assenze**: in Account si indica fino a quando e il sostituto, che riceve
  le nuove assegnazioni.
- **Sommario**: grafici di aperte/risolte per settimana e giorni medi per risolvere.
- **Email in entrata**: `php artisan tracker:mail-in < messaggio.eml` (da
  fetchmail o dal server di posta) o POST su `/mail/inbound` con
  `X-Tracker-Token`. Le risposte alle notifiche diventano note, private se
  l'anomalia ha note private che il mittente può vedere. Valgono solo le
  email che il proprio server di posta ha autenticato (Authentication-Results con
  DMARC, DKIM o SPF del dominio del mittente; `TRACKER_MAIL_IN_AUTHSERV_ID`,
  obbligatorio: è il nome del proprio server in quell'intestazione). Le risposte
  automatiche (ferie, ricevute, mancate consegne) sono ignorate.
- **Webhook** (Gestisci → Webhook): JSON firmato (HMAC) o testo per Slack
  e Mattermost, scheda per Teams (indirizzo dai «Flussi di lavoro»); mai anomalie o note private, e le anomalie dei progetti
  privati solo dai webhook di quel progetto.
- **Git**: webhook dei push di GitHub, GitLab o Gitea su `/git/webhook`;
  «#123» o «PRT-123» aggiungono una nota, «fixes #1, #2» porta le anomalie in
  `fix_status`; le righe «Merge pull request #45» e «PR #45» sono ignorate.
- **Allegati su S3**: `TRACKER_ATTACHMENTS_DISK=s3` con le variabili `AWS_*`.
- **Feed RSS** personale (Account) ed esportazione Word dalla stampa.

## Dove si personalizza

| File | Contenuto | Modificabile dopo l'installazione |
|---|---|---|
| `config/tracker/statuses.php` | Preset di stati proposti all'installazione | Non cambia gli stati esistenti |
| `config/tracker/roles.php` | Ruoli, etichette, permessi | Sì, dopo un deploy |
| `config/tracker/general.php` | Lingue dei nomi, fuso orario, codice d'installazione, ruolo del primo utente | Sì |
| `config/tracker/formatting.php` | Markdown, link a ticket/note, menzioni, tag HTML consentiti | Sì |
| `config/tracker/fields.php` | Priorità, gravità, privati di default, allegati, ticket per pagina | Sì |
| `config/tracker/recap.php` | Stati del recap e soglia di attesa | Sì |
| `config/tracker/notifications.php` | Eventi, valori iniziali, ora del riepilogo | Sì |
| `config/tracker/users.php` | Valori proposti per interni e clienti, lunghezza password generata, numero di suggerimenti @ | Sì |
| `config/tracker/dashboard.php` | Situazione ticket: giorni massimi di attesa per priorità, stati di rilascio, testi | Sì |
| `config/tracker/mcp.php` | Accesso AI: attivo/spento, durate dei token, limite di richieste | Sì |
| `config/tracker/mail.php` | Email in entrata: token, progetto e categoria delle nuove anomalie | Sì |
| `config/tracker/git.php` | Integrazione Git: segreto, utente, stato per «fixes #123» | Sì |
| `config/tracker/sso.php` | Accesso singolo OpenID Connect | Sì |
| `config/tracker/retention.php` | Giorni di conservazione per la pulizia notturna | Sì |
| Pannello Stati | Stati, colori, workflow, permessi per stato (nel database) | Sì, subito |

Dopo ogni modifica ai file: `php artisan tracker:check-config`. Applica le stesse
regole del pannello; va eseguito anche al deploy prima di `config:cache`.

## Ambienti

`compose.production.yaml` è per la produzione; `compose.yaml` e `Dockerfile` nella
cartella principale sono solo per lo sviluppo. Gestisci → **Stato del sistema**
mostra se database, coda, scheduler, email e allegati funzionano.

Le date sono salvate in UTC e mostrate nel fuso `TRACKER_TIMEZONE`
(predefinito `Europe/Rome`).

## Codice

- `app/Support/Statuses/StatusSetRules.php`: tutte le regole e gli avvisi sugli
  stati. Le usano installazione, pannello e `tracker:check-config`.
- `app/Support/Statuses/StatusSetRepository.php`: carica e salva l'insieme degli
  stati in una transazione.
- `app/Support/Statuses/Workflow.php`: unico punto che decide in quali stati un
  utente può portare un ticket.
- `app/Livewire/Concerns/EditsStatusSet.php` +
  `resources/views/livewire/partials/status-editor.blade.php`: editor condiviso.
- `app/Livewire/Install/Installer.php`, `app/Livewire/Admin/StatusManager.php`.
- `app/Mcp/TrackerServer.php` + `app/Mcp/Tools/`: server e strumenti MCP;
  rotta in `routes/ai.php`, token in `app/Livewire/Account/AiAccess.php`.

Nel database gli stati sono identificati dalla chiave (es. `work_in_progress`),
mai dal nome: rinominare o tradurre uno stato non rompe nulla. `legacy_id` è il
numero dello stato nel vecchio tracker, per l'import dei dati.

## Lingue

Italiano e inglese: ognuno sceglie la sua in **Preferenze**, quella predefinita sta in
**Gestisci → Impostazioni**. Per aggiungerne un'altra bastano un file di traduzioni e una
riga di configurazione: [docs/LINGUE.md](docs/LINGUE.md).

## Controlli

```sh
docker compose exec app composer test
```

Esegue `tracker:check-config`, Pint, Larastan (livello 8) e i test Pest. I test
usano sempre SQLite in memoria: `tests/TestCase.php` si ferma se il database
configurato è un altro, per non svuotare quello di sviluppo.

## Licenza

Tracker si può usare, modificare e distribuire gratuitamente, anche in azienda.
**Non si può rivendere**, né far pagare un prodotto o un servizio (hosting e
assistenza compresi) basato in gran parte su Tracker: vedi [LICENSE](LICENSE)
(MIT con Commons Clause).

Alcuni file dell'interfaccia sono di terzi e restano sotto le loro licenze, tra
cui la GPL: sono elencati in [THIRD-PARTY.md](THIRD-PARTY.md) e il divieto di
rivendita non li riguarda.
