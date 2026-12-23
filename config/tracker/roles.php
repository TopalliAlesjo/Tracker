<?php

/*
 * Ruoli dell'applicazione.
 *
 * - La chiave (es. "developer") è salvata nel database: non rinominarla dopo
 *   l'installazione. Etichette e permessi si possono cambiare liberamente.
 * - "can" elenca i permessi del ruolo. "*" li concede tutti. Permessi:
 *     statuses.manage  gestire stati, colori, transizioni e permessi;
 *     mcp.use          collegare un assistente AI via MCP (config/tracker/mcp.php);
 *     notes.private    vedere le note private in tutti i progetti a cui accede
 *                      (ai clienti si può concedere progetto per progetto);
 *     notes.add        aggiungere note;
 *     notes.edit_any   modificare ed eliminare le note degli altri;
 *     tickets.report   aprire ticket;
 *     tickets.update   modificare i campi dei ticket;
 *     tickets.assign   assegnare i ticket;
 *     tickets.view_private  vedere i ticket privati degli altri;
 *     tickets.bulk     azioni su più ticket insieme;
 *     tickets.delete   eliminare ticket;
 *     due_date.update  impostare la data di scadenza;
 *     recap.view       vedere Situazione ticket e il recap dei ticket in attesa;
 *     audit.view       vedere il registro delle attività amministrative;
 *     users.manage     creare e modificare utenti e i loro accessi ai progetti;
 *     projects.manage  creare e modificare progetti e versioni.
 *     custom_fields.manage  campi personalizzati (manage_custom_fields_threshold).
 *     tickets.update_readonly  modificare le anomalie risolte o chiuse (update_readonly_bug_threshold).
 *     time.track       registrare e vedere il tempo impiegato (time_tracking_edit/view_threshold).
 *     time.report      resoconto del tempo impiegato (time_tracking_reporting_threshold).
 *     webhooks.manage  webhook in uscita verso altri servizi.
 *     system.view      pagina «Stato del sistema».
 *     mcp.manage       Gestisci → AI e MCP: strumenti, token di tutti, registro chiamate.
 *   Permessi allineati alle soglie del vecchio tracker (tra parentesi):
 *     notes.edit_own   modificare ed eliminare le proprie note (bugnote_user_edit_threshold);
 *     notes.revisions  vedere le versioni precedenti delle note (bug_revision_view_threshold);
 *     tickets.monitor  seguire un ticket (monitor_bug_threshold);
 *     tickets.monitor_others  aggiungere o togliere altri osservatori;
 *     tickets.move     spostare un ticket in un altro progetto (move_bug_threshold);
 *     tickets.set_private  rendere privato o pubblico un ticket esistente (change_view_status_threshold);
 *     tickets.sticky   fissare un ticket in cima all'elenco (set_bug_sticky_threshold);
 *     tickets.print    stampare l'elenco (print_reports_threshold);
 *     tickets.reopen   riaprire un ticket risolto (reopen_bug_threshold);
 *     history.view     vedere la cronologia (view_history_threshold);
 *     summary.view     vedere il Sommario (view_summary_threshold);
 *     manage.view      menu Gestisci (manage_site_threshold);
 *     attachments.upload  allegare file (upload_bug_file_threshold);
 *     attachments.delete  eliminare allegati altrui (delete_attachments_threshold);
 *     tags.attach / tags.detach / tags.manage  etichette (tag_attach/detach/edit_threshold);
 *     filters.create / filters.share  salvare filtri, anche condivisi (stored_query_*);
 *     config.manage    soglie e workflow per progetto (manage_configuration_threshold);
 *     tickets.remind   inviare un promemoria via email (bug_reminder_threshold).
 * - "legacy_level" è il livello di accesso del vecchio tracker corrispondente, usato solo
 *   dall'import dei dati.
 *
 * Il ruolo si può cambiare anche progetto per progetto dalla scheda utente.
 *
 * Chi può impostare ciascuno stato non si decide qui: si sceglie dal pannello
 * Gestisci → Stati e workflow.
 *
 * Dopo una modifica: php artisan tracker:check-config
 */

return [
    'viewer' => [
        'label' => ['it' => 'osservatore', 'en' => 'viewer'],
        'legacy_level' => 10,
        'can' => [],
    ],
    'reporter' => [
        'label' => ['it' => 'segnalatore', 'en' => 'reporter'],
        'legacy_level' => 25,
        'can' => ['tickets.report', 'notes.add', 'tickets.monitor', 'attachments.upload', 'tags.attach'],
    ],
    'updater' => [
        'label' => ['it' => 'aggiornatore', 'en' => 'updater'],
        'legacy_level' => 40,
        'can' => [
            'tickets.report', 'notes.add', 'tickets.monitor', 'attachments.upload', 'tags.attach',
            'tickets.update', 'tickets.set_private', 'tickets.print', 'tickets.bulk',
        ],
    ],
    'developer' => [
        'label' => ['it' => 'sviluppatore', 'en' => 'developer'],
        'legacy_level' => 55,
        'can' => [
            'tickets.report', 'notes.add', 'tickets.monitor', 'attachments.upload', 'tags.attach',
            'tickets.update', 'tickets.set_private', 'tickets.print', 'tickets.bulk',
            'mcp.use', 'notes.private', 'notes.edit_own', 'notes.edit_any', 'tickets.assign', 'tickets.view_private',
            'tickets.delete', 'tickets.move', 'tickets.monitor_others', 'tickets.reopen', 'history.view',
            'attachments.delete', 'tags.detach', 'tags.manage', 'filters.create', 'tickets.remind',
            'time.track', 'notes.revisions',
        ],
    ],
    'manager' => [
        'label' => ['it' => 'manager', 'en' => 'manager'],
        'legacy_level' => 70,
        'can' => [
            'tickets.report', 'notes.add', 'tickets.monitor', 'attachments.upload', 'tags.attach',
            'tickets.update', 'tickets.set_private', 'tickets.print', 'tickets.bulk',
            'mcp.use', 'notes.private', 'notes.edit_own', 'notes.edit_any', 'tickets.assign', 'tickets.view_private',
            'tickets.delete', 'tickets.move', 'tickets.monitor_others', 'tickets.reopen', 'history.view',
            'attachments.delete', 'tags.detach', 'tags.manage', 'filters.create', 'tickets.remind',
            'due_date.update', 'recap.view', 'summary.view', 'manage.view', 'tickets.sticky', 'filters.share', 'config.manage',
            'tickets.update_readonly', 'time.track', 'time.report', 'notes.revisions',
        ],
    ],
    'administrator' => [
        'label' => ['it' => 'amministratore', 'en' => 'administrator'],
        'legacy_level' => 90,
        'can' => ['*'],
    ],
];
