<?php

/*
 * Sanctum serve solo per i token degli assistenti AI (MCP). Le altre opzioni
 * restano quelle del pacchetto.
 */

return [
    // Nessuna autenticazione da sessione o cookie sulle rotte protette da token:
    // l'endpoint MCP accetta solo "Authorization: Bearer <token>".
    'guard' => [],

    // Nessuna rotta /sanctum/csrf-cookie: non si usa l'autenticazione SPA.
    'routes' => false,

    // La scadenza è scelta per ogni token (config/tracker/mcp.php).
    'expiration' => null,
];
