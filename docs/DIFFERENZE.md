# Differenze dal vecchio tracker personale

Tracker replica il vecchio tracker personale (pagine, aspetto `css/modern`, logica e
permessi). Qui sono elencate le differenze **volute** o **note**. Regola: per il
comportamento visibile vince il vecchio tracker; per architettura e sicurezza vince 
Tracker.

Legenda: **Sicurezza** = scelta più rigida del vecchio tracker; **Solo Tracker** =
funzione che il vecchio tracker non ha, mantenuta con l'aspetto del vecchio tracker; **Omesso** =
non replicato; **Diverso** = stesso scopo, comportamento diverso.

## Accesso e account

| Tema | Vecchio tracker | Tracker | Tipo |
|---|---|---|---|
| Installazione | `admin/install.php`, impostazioni in `config_inc.php` | Procedura in sei passi (sette con l'import) che lascia Tracker pronto all'uso; indirizzo, fuso orario ed email si cambiano da Gestisci → Impostazioni | Solo Tracker |
| Uscita | Link `logout_page.php` (GET) | Pulsante con modulo POST e token CSRF | Sicurezza |
| Email in entrata | EmailReporting si fida del mittente | Solo email autenticate dal server di posta (DMARC, DKIM o SPF del dominio del mittente) | Sicurezza |
| Verifica in due passaggi | Non presente | Dopo 5 codici errati si torna alla password, dopo 20 in 24 ore blocco | Sicurezza |
| Accesso singolo | Non presente | Solo email verificata dal provider; l'account si lega al soggetto OIDC al primo accesso | Sicurezza |
| Lunghezza password | Nessun minimo | Almeno 12 caratteri | Sicurezza |
| Password importate | MD5 | Accettate, convertite in bcrypt al primo accesso | Sicurezza |
| Nuovi utenti | Email con link di conferma | Invito via email, password generata (mostrata una volta) o scritta dall'amministratore; cambio obbligatorio al primo accesso | Solo Tracker |
| Riautenticazione | `reauthentication_expiry` | `password.confirm`, 300 secondi, prima delle pagine di gestione | Diverso (stesso tempo) |
| Token API | `api_tokens_page.php`, senza scadenza, per tutti | «Assistenti AI»: guida per ogni programma con verifica dal vivo, scadenza obbligatoria, solo ruoli con `mcp.use` (sviluppatore, manager, amministratore) | Sicurezza |
| Cambio email | Senza password attuale | Serve la password attuale (il recupero password passa dall'email) | Sicurezza |
| Sessioni dopo il cambio password | Restano aperte | Le altre sessioni si chiudono (anche con sessioni su file) e le chiavi AI/API vengono revocate | Sicurezza |
| Verifica in due passaggi | Non presente | TOTP con codici di recupero, obbligatoria per ruolo se configurata | Solo Tracker |
| Accesso singolo | Plugin esterni | OpenID Connect integrato; solo per account già esistenti | Solo Tracker |
| Assenza e sostituto | Non presente | In Account: le assegnazioni vanno al sostituto fino alla data indicata | Solo Tracker |
| Ritardo di reindirizzamento | Pagina «Operazione completata» che reindirizza dopo N secondi | Reindirizzamento immediato con il messaggio in cima alla pagina; la preferenza si salva ma non ha effetto | Diverso |
| Indirizzo nei link | `$g_path`, o ricavato dalla richiesta se non impostato | Sempre `APP_URL`: l'header Host della richiesta non conta mai | Sicurezza |

## Anomalie

| Tema | Vecchio tracker | Tracker | Tipo |
|---|---|---|---|
| Leggibilità | Stato come quadratino colorato, riassunto in fondo alla riga | Stato come etichetta colorata, gravità evidenziata da «maggiore» in su, riassunto subito dopo l'ID nell'elenco predefinito, colonna «Assegnata a» con iniziali e nome (al posto del nome sotto lo stato), colonna «Progetto» automatica quando l'elenco mostra più progetti, priorità con icona e nome, dettaglio con i dati in tre gruppi (stato, persone, contesto) mostrati una sola volta, cronologia «vecchio → nuovo» | Interfaccia |
| Versioni delle note | «Visualizza revisioni» su una pagina a parte | Pulsante «N versioni» sulla nota che apre la linea del tempo in un popup, con le righe aggiunte e tolte rispetto alla versione precedente; permesso `notes.revisions` (sviluppatore in su) o autore della nota. Importate da `bug_revision_table` (solo il tipo nota) | Interfaccia |
| Identità | Nome del vecchio tracker, tema verde | Nome Tracker, non modificabile, rosa dei venti `public/images/tracker.svg` (`tracker-light.svg` su fondo scuro, `tracker-icon.svg` per la scheda del browser), palette predefinita «Rosso e nero»; il verde non è tra le palette | Solo Tracker |
| Situazione ticket | Nessuna (solo il Recap personalizzato) | Cruscotto `/situation` per chi ha `recap.view`: ticket aperti in ordine di intervento, numeri, stati in cui si fermano, carico per persona e progetto, andamento | Solo Tracker |
| Accesso AI | Nessuno (solo API REST) | Server MCP integrato su `/mcp` con 19 strumenti che agiscono con i permessi dell'utente del token, e pagina Gestisci → AI e MCP | Solo Tracker |
| Anteprima allegati | Solo immagini sotto il nome | Popup con anteprima di immagini, PDF e video e lettura del codice (php, html, js…) come testo; nessuna anteprima per gli eseguibili | Interfaccia |
| Estensioni bloccate | Elenco di `config_inc.php` | Elenco più ampio (eseguibili, script, `.php`, `.sh`…), in `config/tracker/fields.php` | Sicurezza |
| Allegati visualizzati | In linea secondo il tipo | In linea solo immagini raster; il resto si scarica (niente HTML/SVG eseguibile) | Sicurezza |
| Assegnatario | Qualunque utente sopra `handle_bug_threshold` | Solo chi ha `tickets.assign` nel progetto | Diverso |
| Conflitto di modifica | `last_updated`: qualunque aggiornamento dopo l'apertura blocca il salvataggio | Bloccano solo le modifiche ai campi; note, allegati, etichette e osservatori aggiunti da altri no | Diverso |
| Notifiche di un salvataggio | Un'email per ogni evento | Un solo avviso per destinatario per ogni salvataggio, inviato solo se il salvataggio riesce; nella descrizione modificata si avvisano solo le menzioni nuove | Solo Tracker |
| Gestione etichette | Pagina sotto Gestisci (`tag_edit_threshold`) | Aperta anche a chi ha `tags.manage` senza il menu Gestisci (sviluppatore) | Diverso |
| Anomalia risolta in sola lettura | `bug_readonly_status_threshold` = risolta, `update_readonly_bug_threshold` = manager | Uguale: da risolta in su la modifica solo chi ha `tickets.update_readonly` (manager, amministratore); tutti possono chiuderla o riaprirla con una nota. Soglia in `config/tracker/fields.php` (`readonly_from`) | Uguale |
| Colori della scadenza | Classi `due-0/1/2` senza CSS nel tema personale | Replicate così come sono (nessun colore) | Uguale |
| Stampa | Esportazione Word e HTML | Pagina stampabile con le icone «Word 2000» (.doc) e «Word View» (HTML); CSV ed Excel nell'elenco | Uguale |
| RSS | `issues_rss.php` con chiave ricavata dalla password | `/rss/issues` con chiave per utente (Account → Feed RSS, «Nuova chiave» la cambia); i vecchi indirizzi RSS del vecchio tracker non valgono | Diverso |
| Campi personalizzati | Soglie con livelli numerici, filtri per campo | Soglie con i ruoli; colonne `custom_nome` in elenco, stampa ed esportazione; nessun filtro per campo personalizzato; valori dinamici (`=versions`…) non supportati | Diverso |
| Changelog | Solo versioni non obsolete | Uguale, con «Mostra le versioni obsolete» (richiesta aperta del vecchio tracker) | Solo Tracker |
| A capo nei testi | Salvati come arrivano | Sempre `\n`: salvare il modulo senza cambiare il testo non registra modifiche | Solo Tracker |
| Colonne per progetto | Copia delle colonne tra progetti | Colonne per utente (vista, stampa, esportazione) senza copia | Omesso |
| Link «Modifica» del segnalatore | Nella riga del segnalatore | Non presente | Omesso |
| Piè di pagina | Versione del vecchio tracker e link | Non presente | Omesso |
| Tempo impiegato | `time_tracking_enabled` spento di default | Acceso di default (`TRACKER_TIME_TRACKING`), stesse soglie: sviluppatore registra, manager fa il resoconto; senza fatturazione | Diverso |
| Anomalie simili | Non presente (richiesta aperta) | Suggerite mentre si scrive il riassunto | Solo Tracker |
| Voti | Non presente (richiesta aperta) | «+1» per utente, colonna «Voti»; il segnalatore non vota | Solo Tracker |
| Più assegnatari | Non presente | Un assegnatario più collaboratori (avvisati come assegnatari) | Solo Tracker |
| Codice leggibile | Solo ID numerico | ID numerico invariato, più `CODICE-ID` se il progetto ha un codice | Solo Tracker |
| Etichette per progetto | Globali (richiesta aperta) | Globali o di un progetto | Solo Tracker |
| Note private come predefinito | `default_bugnote_view_status` globale | Per ruolo (`private_notes_by_default_roles`) | Diverso |
| Testi predefiniti per le note | Non presente | Personali o condivisi, per progetto | Solo Tracker |
| Assegnatario e collaboratori spostando un'anomalia | Restano anche se nel nuovo progetto non hanno accesso | Chi non può lavorare nel nuovo progetto viene tolto, con la riga in cronologia | Sicurezza |
| Campi obbligatori alla risoluzione o chiusura | Controllati solo nella pagina «Cambia stato» | Controllati da ogni via: modifica, azioni di gruppo, API, assistenti AI, Git | Correttezza |
| Stampa e Word | Nessun limite | Al massimo 2.000 anomalie per pagina (`print_max` in `config/tracker/fields.php`); CSV ed Excel senza limiti | Prestazioni |
| Registro modifiche, Rilasci e Tempo impiegato | Elencano tutto | Totali completi, ma al massimo 500 anomalie per versione (3.000 per pagina) e 1.000 nel tempo impiegato; il resto con «Visualizza anomalie» o il CSV | Prestazioni |
| Copia di un'anomalia | Note con la data della copia (a scelta) | Note con le date originali, allegati copiati e immagini nel testo che puntano ai file della copia | Correttezza |
| Risposte automatiche via email | Dipende dal plugin | Ignorate (ferie, ricevute, mancate consegne) | Solo Tracker |
| Risposte via email alle note private | Dipende dal plugin | Se l'anomalia ha note private e il mittente può vederle, la risposta resta privata (si può rendere pubblica dalla pagina) | Sicurezza |
| Campi personalizzati nelle copie | Copiati tutti | Copiati solo quelli che chi copia può leggere nell'anomalia di partenza | Sicurezza |
| Valori di un filtro | Senza limite | Al massimo 1000 per campo | Sicurezza |
| Etichette di un progetto | Non presenti | Spostando o copiando un'anomalia in un altro progetto non la seguono; le vede solo chi vede il progetto | Solo Tracker |
| Conteggi e filtri | Allegati, autore delle note e relazioni contano anche ciò che l'utente non può aprire | Contano solo note, allegati e anomalie collegate che l'utente può leggere | Sicurezza |
| Timeline | Eventi ricavati dalla cronologia | I file di note private non compaiono a chi non le legge; un file eliminato lo vede solo chi l'ha eliminato o chi legge le note private | Sicurezza |
| Commit «fixes» verso uno stato non raggiungibile | Dipende dal plugin | Lo stato non cambia, la nota del commit resta | Solo Tracker |
| Oggetto delle email in entrata | Dipende dal plugin | Riferimento valido solo come `[Progetto #123]` o `[Progetto 0000123]` (7 cifre): `[Errore 500]` apre una nuova anomalia | Solo Tracker |
| Scadenza automatica | Non presente | Ore per priorità (`due_hours_by_priority`), spenta di default | Solo Tracker |
| Anomalie ferme | Non presente | Riquadro nella mia vista e avviso all'assegnatario dopo `stale_days` | Solo Tracker |
| Modifica rapida dall'elenco | Solo azioni di gruppo | Menu per priorità, «assegna a me», stato | Solo Tracker |
| Ricerca | Campo del filtro | Anche ricerca globale in anomalie, note e allegati dal riquadro «Anomalia #» | Solo Tracker |
| La mia vista | `my_view_boxes` in configurazione | Ogni utente sceglie riquadri e ordine | Diverso |
| Email in entrata | Plugin EmailReporting | Comando e endpoint integrati; mittente = utente esistente | Solo Tracker |
| Webhook e Git | Plugin Source Integration | Webhook in uscita e push GitHub/GitLab/Gitea integrati | Solo Tracker |
| Editor di testo | Area di testo semplice | Area di testo con anteprima Markdown, `@` per menzionare, immagini incollate | Solo Tracker |
| Menzioni e notifiche | Email per eventi configurati | Email subito/riepilogo giornaliero/mai, in coda | Solo Tracker |

## Progetti e utenti

| Tema | Vecchio tracker | Tracker | Tipo |
|---|---|---|---|
| Progetto privato | Visibile solo agli iscritti | Il flag si salva e si importa, ma la visibilità dipende dal tipo di utente: gli interni vedono tutti i progetti, i clienti solo quelli assegnati | Diverso |
| Limiti per cliente | Non presenti | Note private, «solo le sue anomalie» e versione visibile per progetto | Solo Tracker |
| Cliente limitato a una versione | Non presente | Le sue segnalazioni ricevono sempre la sua versione e non può toglierla; una versione che limita un cliente non si può eliminare finché non gli si cambia versione | Solo Tracker |
| Tipo di utenza | Solo livello di accesso | Interno (tutti i progetti) o Cliente (progetti assegnati) | Solo Tracker |
| Stati | `$g_status_enum_string` e workflow in configurazione | Gestisci → Stati e workflow: scheda di ogni stato, mappa, prova per ruolo e tabella completa | Solo Tracker |
| Pulsante «Riapri» | Porta sempre a `$g_bug_reopen_status` (feedback) | Porta a «feedback» se il workflow lo prevede, altrimenti al primo stato aperto raggiungibile | Diverso |
| Valori di campi personalizzati non più previsti | Spariscono dal modulo di modifica | Restano visibili come «non più previsto» e va scelto un valore nuovo | Diverso |
| Registro attività | Non presente | Registro delle operazioni amministrative | Solo Tracker |

## Dati in sviluppo

- Il database di sviluppo è stato creato prima della replica: alcuni stati hanno
  ancora le vecchie etichette (es. «Assegnata»). Un'installazione nuova usa le
  etichette del vecchio tracker di `config/tracker/statuses.php`.

## API REST (`/api/rest`)

Implementati: `users/me`, `projects`, `issues` (elenco con ricerca e filtri
standard, creazione), `issues/{id}` (lettura, modifica, eliminazione), note,
allegati, etichette, relazioni e osservatori (vedi README).

| Tema | Vecchio tracker | Tracker | Tipo |
|---|---|---|---|
| Endpoint | API completa | Mancano utenti, filtri salvati, versioni e configurazione | Omesso |
| Errori di validazione | 400 con messaggio | 422 con gli errori per campo (formato di Laravel) | Diverso |
| Elenco `issues` | Ogni anomalia con note, allegati e relazioni | Solo i campi dell'anomalia; il dettaglio si legge con `issues/{id}` | Diverso |
| `status.id` | Valore numerico del vecchio tracker (es. 50) | Id dello stato in Tracker; `name` è la chiave dello stato | Diverso |
| Indirizzo | Anche `api/rest/index.php/...` | Solo `api/rest/...` | Omesso |
| Nota privata | Errore se l'utente non può scriverla | Salvata come pubblica | Diverso |
| Email degli utenti | `email` secondo `show_user_email_threshold` | `email` solo per sé stessi e per chi ha `users.manage`; per gli altri la chiave manca. Restano `id`, `name` e `real_name` | Sicurezza |
| Limite | Nessuno | 120 richieste al minuto per utente (`TRACKER_MCP_REQUESTS_PER_MINUTE`), massimo 100 anomalie per pagina | Sicurezza |

## Import dal vecchio tracker

- Dall'installazione guidata gli stati usati nel vecchio tracker hanno una corrispondenza
  esplicita (anche più stati in uno). I nomi personali si leggono solo se salvati
  nel database (`status_enum_string`), non da `config_inc.php`. Solo MySQL/MariaDB.
- Campi personalizzati importati con collegamenti ai progetti, valori e cronologia; le date diventano `AAAA-MM-GG`, le soglie diventano ruoli.
- La configurazione del workflow non viene letta dal database del vecchio tracker: gli
  stati vengono dal preset (che replica quelli del vecchio tracker personale) e si
  modificano da Gestisci → Stati e workflow. Ogni stato usato deve avere un `legacy_id`.
