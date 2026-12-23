<?php

/*
 * Pulizia periodica (tracker:cleanup, ogni notte). Giorni di conservazione;
 * 0 = non cancellare mai. Anomalie, note, cronologia e allegati non si
 * cancellano mai da qui.
 */
return [
    // Notifiche della campanella già lette.
    'read_notifications_days' => 90,
    // Notifiche della campanella non lette (molto vecchie).
    'unread_notifications_days' => 365,
    // Voci del riepilogo giornaliero non inviate (es. utente disattivato).
    'digest_items_days' => 30,
    // Lavori della coda falliti.
    'failed_jobs_days' => 30,
    // Registro delle chiamate degli assistenti AI (Gestisci → AI e MCP).
    'mcp_calls_days' => 90,
    // Registro attività amministrative (0 = tenerlo per sempre).
    'audit_log_days' => 0,
];
