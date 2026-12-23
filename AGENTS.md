# Istruzioni per agenti

- PHP e Composer non sono installati sull'host: usa sempre Docker
  (`docker compose exec app ...`). Non installare PHP sull'host.
- Prima di consegnare: `docker compose exec app composer test` (config, Pint,
  Larastan livello 8, Pest) deve passare.
- I test usano SQLite in memoria. Non rimuovere le voci `<server>` in
  `phpunit.xml` né il controllo in `tests/TestCase.php`: senza, i test svuotano il
  database MySQL di sviluppo.
- Livewire 4: `wire:model.blur` non invia nulla al server. Usa `wire:model.live.blur`
  quando il server deve reagire all'uscita dal campo.
- Le regole sugli stati stanno solo in `App\Support\Statuses\StatusSetRules`; i
  permessi di transizione solo in `App\Support\Statuses\Workflow`. Non duplicarli.
- Testi scritti in italiano nel codice, sempre dentro `__('…')`, con la traduzione in
  `lang/en.json` (`docs/LINGUE.md`). Nel database (cronologia, registro attività) si
  salva l'italiano e si traduce quando si mostra. Nessuna risorsa esterna (CDN, font remoti).
- MCP: gli strumenti in `app/Mcp/Tools` agiscono come `$request->user()` e usano
  `Workflow`/permessi dei ruoli come l'interfaccia. L'endpoint accetta solo token
  Sanctum con abilità `mcp` (`config/sanctum.php` ha `guard => []`: non cambiarlo,
  altrimenti la sessione del browser varrebbe come token). Nuovi permessi vanno in
  `Roles::PERMISSIONS`.
- API REST compatibile con il vecchio tracker (`routes/api.php`, prefisso `api/rest`): stessi
  token Sanctum dell'MCP (abilità `api` o `mcp`), stesso formato JSON del
  vecchio tracker (`App\Support\Api\RestJson`). Ogni modifica passa da
  `TicketService`, la visibilità da `ProjectPermissions`.
- Differenze volute dal vecchio tracker: annotale in `docs/DIFFERENZE.md`.
