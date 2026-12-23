<?php

/*
 * Integrazione con Git (come il plugin Source Integration del vecchio tracker).
 * Webhook «push» di GitHub, GitLab o Gitea verso /git/webhook:
 * - GitHub/Gitea: content type JSON e segreto = TRACKER_GIT_SECRET (firma HMAC);
 * - GitLab: «Secret token» = TRACKER_GIT_SECRET.
 * Nei messaggi di commit «#123» o «PRJ-123» aggiungono una nota all'anomalia;
 * «fixes #123» (anche closes, resolves, risolve, chiude) la porta in fix_status.
 */
return [
    // Vuoto = integrazione disattivata.
    'secret' => env('TRACKER_GIT_SECRET'),

    // Utente di Tracker che scrive le note e cambia gli stati (con i suoi permessi).
    'username' => env('TRACKER_GIT_USER'),

    // Chiave dello stato per i commit con «fixes» (vuoto = solo nota).
    'fix_status' => env('TRACKER_GIT_FIX_STATUS', 'resolved'),
];
