# Lingue

Tracker è in italiano e in inglese. Ogni utente sceglie la sua in **Preferenze**; quella
predefinita (anche per le email a chi non ha scelto) si imposta in **Gestisci →
Impostazioni**. Prima di entrare si cambia dal menu in alto a destra.

## Aggiungere una lingua

Esempio con lo spagnolo:

1. In `config/tracker/general.php` aggiungere una riga a `locales`:

   ```php
   'locales' => ['it' => 'Italiano', 'en' => 'English', 'es' => 'Español'],
   ```

2. Copiare `lang/en.json` in `lang/es.json` e tradurre i valori a destra. A sinistra c'è il
   testo italiano e non si tocca. Le parole con i due punti (`:name`, `:count`), `%s` e i
   separatori `|` tra singolare e plurale devono restare.
3. Copiare `lang/it/validation.php` in `lang/es/validation.php` e tradurlo.
4. Lanciare `docker compose exec app composer test`: un controllo segnala i testi mancanti e
   i segnaposto persi, per ogni lingua.

La lingua compare da sola in Preferenze, Impostazioni, accesso, installazione e nei nomi
degli stati. Un testo senza traduzione si vede in italiano.

## Aggiungere un testo

Si scrive in italiano dentro `__('…')` e si aggiunge la riga in `lang/en.json`:

```php
__('Progetto «:name» creato.', ['name' => $project->name])
```

Le etichette in una costante o in `config/tracker` restano in italiano e si traducono dove si
mostrano: `__($label)`. Per i testi usati dal JavaScript: `window.translate('…')`, con il testo
elencato in `resources/views/layouts/head.blade.php`.

Date e numeri: `LocalTime::format()`, `Locales::date()` e `Locales::number()`, mai `format()` o
`number_format()` diretti.

## Che cosa resta in italiano

- Ciò che scrivono le persone: anomalie, note, nomi di progetti, categorie e stati (gli stati
  hanno un nome per lingua, in Gestisci → Stati e workflow).
- I comandi da terminale e le descrizioni degli strumenti MCP, che legge l'assistente AI.
- Cronologia e registro attività nel database: si salvano in italiano e si traducono quando
  si mostrano.
