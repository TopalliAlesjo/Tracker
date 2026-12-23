<?php

/*
 * Accesso degli assistenti AI tramite MCP (Model Context Protocol).
 *
 * L'endpoint è /mcp. Ogni utente crea i propri token da «Assistenti AI» e l'AI
 * agisce con i suoi permessi: vede e fa solo ciò che può fare l'utente.
 * Serve il permesso "mcp.use" nel ruolo (config/tracker/roles.php); se viene
 * tolto, i token esistenti smettono di funzionare.
 */

return [
    // false disattiva l'endpoint /mcp e la pagina dei token.
    'enabled' => (bool) env('TRACKER_MCP_ENABLED', true),

    // Durate selezionabili per un nuovo token, in giorni. La prima è quella proposta.
    'token_lifetimes' => [90, 30, 365],

    // Richieste al minuto consentite per ciascun utente (un assistente che legge
    // un elenco di ticket ne fa facilmente decine di fila).
    'requests_per_minute' => (int) env('TRACKER_MCP_REQUESTS_PER_MINUTE', 120),
];
