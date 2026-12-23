# Avanzamento della replica del vecchio tracker

Riferimento: il vecchio tracker personale su
http://localhost:8091, Tracker su http://localhost:8092. Le differenze sono in
[DIFFERENZE.md](DIFFERENZE.md).

Controlli a ogni commit: `docker compose exec app composer test` (config, Pint,
Larastan livello 8, Pest su SQLite in memoria). Ultimo risultato: 328 test verdi.

## Fase 1: base visiva e dati di prova — completata

- Risorse del vecchio tracker copiate in `public/ui/` (Bootstrap 3, Ace, Font
  Awesome 4.7, Select2, Dropzone, `css/modern/*`, `modern-ui.js`), nessuna
  risorsa esterna; CSP con nonce.
- Layout (`layouts/app`, barra, menu laterale, briciole, scelta del progetto,
  tema chiaro/scuro), pagine di accesso in due passaggi.
- `DemoSeeder` con progetti, utenti e anomalie di prova.

## Fase 2: anomalie — completata

- Elenco (`view_all_bug_page`) con filtro del vecchio tracker, filtri salvati e
  condivisi, link permanente, colonne configurabili, ordinamento, azioni di
  gruppo, stampa, esportazione CSV/Excel.
- Dettaglio (`view.php`): campi, note con tipo e visibilità, allegati con
  Dropzone, relazioni, osservatori, etichette, cronologia, timeline.
- Segnalazione, modifica, cambio stato con le pagine del vecchio tracker, assegnazione,
  primo piano, spostamento e copia tra progetti, promemoria.
- Permessi allineati alle soglie del vecchio tracker (`config/tracker/roles.php`).

## Fase 3: funzioni personali — completata

- Scadenze con avvisi, la mia vista con i riquadri del vecchio tracker, recap delle
  anomalie in attesa (dalla cronologia), anomalie visitate di recente.
- Avviso di scadenza della sessione e keepalive.
- Sommario, changelog e roadmap.

## Fase 4: gestione e account — completata

- Account, preferenze, colonne, profilo utente.
- Gestisci: panoramica, utenti, progetti (sottoprogetti, stato, visibilità,
  categorie, versioni), stati e workflow, campi personalizzati, etichette,
  webhook, AI e MCP, aspetto, stato del sistema, registro attività.

## Fase 5: API, import e indirizzi — completata

- API REST compatibile con client esistenti sotto `/api/rest` (vedi README).
- Import dal vecchio tracker: utenti, accessi, progetti con sottoprogetti, versioni,
  categorie, anomalie con tutti i campi enumerati, note, cronologia, allegati,
  relazioni, osservatori, etichette. Rieseguibile.
- Indirizzi del vecchio tracker (`view.php?id=…`, `my_view_page.php`, …) reindirizzati
  alle pagine di Tracker.

## Revisione

- Permessi letti una volta per richiesta (pagina anomalia da 117 a 31 query,
  con test di regressione).
- Corretti: spostamento di progetto con categoria/versioni, fuso orario delle
  scadenze, errori persi nel caricamento con Dropzone, file orfani con
  caricamenti multipli rifiutati, categoria obbligatoria senza categorie,
  regole di assegnazione ed eliminazione allegati, filtro predefinito al reset.

## Seconda revisione

- Sicurezza: link `javascript:`/`data:` nelle immagini Markdown, allegati delle
  note private eliminate, sessioni chiuse al cambio password con ogni driver,
  password richiesta per cambiare email, filtri di altri progetti nascosti.
- Clienti limitati a una versione: vedono le anomalie che aprono; le versioni
  che li limitano non si eliminano per sbaglio.
- Filtro «tutti tranne i chiusi» salvato come regola; date impossibili scartate.
- Notifiche unite per salvataggio e inviate dopo il commit; menzioni solo nuove.
- Cronologia degli stati salvata con la chiave (migrazione per i dati esistenti).
- Cambio stato: riapertura con permesso o da segnalatore (risoluzione «riaperta»),
  ID duplicato inesistente come errore, testo conservato, conflitti solo sui campi.
- Editor con anteprima e immagini incollate nelle note e nella segnalazione;
  categorie comuni solo nei progetti che le ereditano; ritardo di refresh;
  «Tutti i progetti» come predefinito; etichette per `tags.manage`.

## Vulnerabilità note del vecchio tracker

Verificate una per una le CVE del vecchio tracker 2024-2026, con un test ciascuna in
`tests/Feature/KnownVulnerabilitiesTest.php`:

- note troppo lunghe (CVE-2025-46556): limite anche nelle azioni di gruppo,
  massimo 10 file per chiamata API; «Passi per riprodurre» e «Informazioni
  aggiuntive» passano a LONGTEXT (il testo con accenti superava il TEXT);
- host header injection e furto di account dal recupero password
  (CVE-2024-23830, CVE-2024-34077): i link usano sempre `APP_URL`;
- confronto delle password con hash MD5 «0e…» (CVE-2025-47776): già sicuro;
- dati di progetti non visibili (CVE-2025-62520, CVE-2024-45792): i filtri
  pubblici di progetti che non si vedono non si possono eliminare;
- HTML nei nomi e CSP (CVE-2026-33517, CVE-2026-40596/40597): già escapati,
  CSP senza `unsafe-inline` per gli script.

## Lacune rispetto al vecchio tracker (blocco B)

- Campi personalizzati: tutti gli 11 tipi del vecchio tracker, soglie di lettura e
  scrittura per ruolo, visibili/obbligatori in segnalazione, modifica,
  risoluzione e chiusura; Gestisci → Campi personalizzati e collegamento dalla
  scheda progetto; cronologia, colonne `custom_nome`, API e import.
- Anomalie risolte o chiuse in sola lettura per chi non è manager (resta
  chiudere/riaprire con una nota).
- API REST: progetti, creazione/modifica/eliminazione anomalie, etichette,
  relazioni, osservatori, filtri standard.
- Feed RSS con chiave personale; esportazione Word e HTML dalla stampa.
- Changelog come il vecchio tracker (versioni non rilasciate incluse, obsolete escluse
  con «Mostra le versioni obsolete»); «Obsoleta» nelle versioni del progetto.
- Corretto: salvando il modulo di modifica, gli a capo del browser (`\r\n`)
  facevano registrare «Descrizione modificata» anche senza modifiche.

## Funzioni richieste (blocchi C, D, E)

- C: anomalie simili, verifica in due passaggi, email in entrata, campanella e
  scelta «solo in Tracker», evento «modifiche ai campi», tempo impiegato con
  resoconto, scadenza per priorità e anomalie ferme, voti, testi predefiniti,
  note private per ruolo, etichette per progetto, codici `PRJ-120`, collaboratori.
- D: scorciatoie collegate (elenco j/k, «e», aiuto «?»), modifica rapida
  dall'elenco, bozza della segnalazione, assenze con sostituto, riquadri della
  mia vista personalizzabili, ricerca globale evidenziata, grafici nel sommario.
- E: webhook in uscita (JSON firmato o Slack), push Git, allegati su S3,
  accesso singolo OpenID Connect, stato del sistema con battito dello
  scheduler, pulizia notturna (`tracker:cleanup`).
- Non fatto: LDAP (serve l'estensione PHP `ldap` nell'immagine Docker);
  filtro per campo personalizzato.

## Prova completa nel browser (14/11)

Percorsi provati da amministratore, sviluppatore e cliente: segnalazione con
anomalie simili, bozza e campo personalizzato; nota con tempo e menzione;
campanella; voto; modifica rapida; ricerca globale; verifica in due passaggi
(attivazione, codice sbagliato, codice valido); assenza con sostituto; testi
predefiniti; codice `DEMO-8`; cambio di stato; webhook con errore registrato;
stato del sistema; visibilità per il cliente (nessuna fuga da ricerca,
duplicati, esportazione); tema chiaro; 375 px. Corretti:

- errore del codice di verifica mostrato due volte;
- schede di Account e Gestisci che andavano a capo in disordine;
- dopo la modifica rapida si tornava in cima all'elenco (ora alla riga);
- assegnazione a un assente: ora il messaggio dice a quale sostituto è andata;
- chi è assente ora lo vede scritto in cima a ogni pagina;
- pagine d'errore 403/404/419/429/500/503 in italiano con l'aspetto di
  Tracker (prima erano quelle in inglese di Laravel), con il messaggio
  specifico quando c'è (es. «va riaperta per modificarla»);
- tendine del modulo dei campi personalizzati che perdevano lo stile;
- campi di posizione dei riquadri non allineati nelle preferenze.

## Nuova area Gestisci

- Rifatte tutte le pagine: panoramica con le cose da sistemare, utenti e
  progetti, stati e workflow (scheda, mappa, prova, tabella), campi, etichette,
  webhook, AI e MCP, aspetto, stato del sistema, registro in frasi leggibili.
- Corretti nella revisione: «Prova» che ignorava riapertura e sola lettura,
  «Riapri» assente se il workflow non passa da «feedback», valori dei campi
  persi quando non più previsti, campo obbligatorio che non si poteva creare,
  interruttori AI che da una pagina vecchia riaccendevano l'accesso.

## Terza revisione

- Salvare «Modifica» non toglie più in silenzio un assegnatario disattivato né
  le versioni già indicate.
- Cambiare o recuperare la password chiude le altre sessioni e revoca le chiavi
  per assistenti AI e API.
- La bozza della segnalazione si scarta solo quando il server ha salvato.
- Indirizzi rovinati: mai un errore del server.
- Webhook per Teams con il formato dei «Flussi di lavoro».
- Promemoria con caselle per i destinatari; barra in alto che non va a capo.

## Installazione guidata

- Sei passi: server, indirizzo, amministratore, email (con prova del server),
  dati, stati. Settimo passo per chi importa dal vecchio tracker, eseguito dallo scheduler.
- Gestisci → Impostazioni per cambiare dopo indirizzo, fuso orario, email.
- Produzione: `compose.production.yaml` e `docker/production/` (Caddy, PHP-FPM, coda e scheduler in un'immagine sola, MySQL con poca memoria), guida e dipendenze in `docs/PRODUZIONE.md`.
- Provata nel browser da un database vuoto con un vecchio tracker MySQL di prova
  (3000 anomalie, stato personalizzato). Da provare su una copia di uno vero.

## Confronto affiancato

Verificati nel browser (1024 px chiaro e scuro, 375 px chiaro): accesso, la mia
vista, elenco, dettaglio, segnalazione con Dropzone, utenti, progetti, stati,
token AI, registro attività.

Da fare:

- confronto a 768 px;
- confronto pagina per pagina di sommario, changelog/roadmap, preferenze,
  colonne e stampa;
- prova dell'import su una copia locale del database del vecchio tracker (mai il
  database di produzione).
