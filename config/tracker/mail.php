<?php

/*
 * Email in entrata: le risposte alle notifiche diventano note, le altre email
 * nuove anomalie. Il mittente deve essere un utente attivo di Tracker.
 *
 * Come far arrivare le email:
 * - dal server di posta o da fetchmail/getmail: «php artisan tracker:mail-in < messaggio.eml»
 *   (il messaggio grezzo sullo standard input);
 * - da un servizio esterno: POST del messaggio grezzo (MIME) su /mail/inbound con
 *   l'header «X-Tracker-Token: <TRACKER_MAIL_IN_TOKEN>».
 */
return [
    // Vuoto = endpoint HTTP disattivato (il comando funziona comunque).
    'token' => env('TRACKER_MAIL_IN_TOKEN'),

    // Progetto e categoria (nome) delle nuove anomalie arrivate via email.
    'project_id' => env('TRACKER_MAIL_IN_PROJECT'),
    'category' => env('TRACKER_MAIL_IN_CATEGORY', ''),

    // Il mittente («From») si falsifica facilmente: si accettano solo email che il
    // server di posta ha autenticato (header Authentication-Results con dmarc=pass,
    // oppure dkim=pass o spf=pass per il dominio del mittente).
    'require_authentication' => (bool) env('TRACKER_MAIL_IN_REQUIRE_AUTH', true),
    // authserv-id del proprio server di posta (es. «mx.azienda.it»): vale solo il
    // suo Authentication-Results, non quelli aggiunti da chi invia. Obbligatorio con
    // require_authentication: se manca ogni email viene rifiutata.
    'authserv_id' => env('TRACKER_MAIL_IN_AUTHSERV_ID', ''),
];
