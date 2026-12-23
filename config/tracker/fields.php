<?php

/*
 * Campi dei ticket. Le chiavi numeriche sono salvate nel database e sono gli
 * stessi valori del vecchio tracker (l'import li copia così come sono): non cambiarle.
 * Le etichette si possono cambiare liberamente.
 */
return [
    // Etichette come in lang/strings_italian.txt del vecchio tracker.
    'priorities' => [
        10 => 'nessuna',
        20 => 'bassa',
        30 => 'normale',
        40 => 'alta',
        50 => 'urgente',
        60 => 'immediata',
    ],
    'default_priority' => 30,
    // Da questa priorità in su il ticket è evidenziato come urgente / alta.
    'urgent_priority' => 50,
    'high_priority' => 40,

    'severities' => [
        10 => 'nuova funzionalità',
        20 => 'banale',
        30 => 'ortografia',
        40 => 'ritocco',
        50 => 'minore',
        60 => 'maggiore',
        70 => 'crash',
        80 => 'blocco',
    ],
    'default_severity' => 50,
    // Da questa gravità in su la gravità è evidenziata (severity_significant_threshold).
    'significant_severity' => 60,

    'reproducibilities' => [
        10 => 'sempre',
        30 => 'qualche volta',
        50 => 'casuale',
        70 => 'non testato',
        90 => 'non riproducibile',
        100 => 'non pertinente',
    ],
    'default_reproducibility' => 70,

    'resolutions' => [
        10 => 'aperta',
        20 => 'risolta',
        30 => 'riaperta',
        40 => 'incapace di riprodurla',
        50 => 'non correggibile',
        60 => 'duplicata',
        70 => 'non è una anomalia',
        80 => 'sospesa',
        90 => 'non verrà corretta',
    ],
    'default_resolution' => 10,
    // Riaprendo un'anomalia la risoluzione diventa «riaperta» ($g_bug_reopen_resolution)
    // e il segnalatore può riaprire le sue anche senza tickets.reopen ($g_allow_reporter_reopen).
    'reopen_resolution' => 30,
    'allow_reporter_reopen' => true,

    'projections' => [
        10 => 'nessuna',
        30 => 'ritocco',
        50 => 'fix minore',
        70 => 'considerevole',
        90 => 'riscrittura',
    ],
    'etas' => [
        10 => 'nessuna',
        20 => 'meno di un giorno',
        30 => '2-3 giorni',
        40 => 'meno di una settimana',
        50 => 'meno di un mese',
        60 => 'più di un mese',
    ],

    // Avvisi di scadenza ($g_due_date_warning_levels): secondi prima della scadenza.
    'due_date_warning_levels' => [
        'overdue' => 0,
        'high' => 86400,
        'medium' => 259200,
        'low' => 604800,
    ],

    // Nuovi ticket privati di default (nel vecchio tracker: $g_default_bug_view_status = VS_PRIVATE).
    'private_by_default' => true,

    // Allegati: dimensione massima in KB ($g_max_file_size = 10 MB) ed estensioni
    // rifiutate. Il vecchio tracker vieta exe, bat, sh, php; qui anche altre estensioni
    // eseguibili o che il browser interpreta (vedi docs/DIFFERENZE.md).
    'attachment_max_kb' => 10240,
    'attachment_blocked_extensions' => ['php', 'phtml', 'phar', 'exe', 'bat', 'sh', 'cmd', 'com', 'js', 'html', 'htm', 'svg'],

    // Ticket per pagina negli elenchi.
    'per_page' => 50,
    // Anomalie al massimo in una pagina di stampa o in un documento Word (CSV ed Excel non hanno limiti).
    'print_max' => 2000,

    // Anomalie in sola lettura (bug_readonly_status_threshold): da 'resolved'
    // (risolte e chiuse, come il vecchio tracker), da 'closed' (solo chiuse) o null (mai).
    // Le modifica solo chi ha tickets.update_readonly; tutti possono chiuderle o riaprirle.
    'readonly_from' => 'resolved',

    // Tempo impiegato sulle note (time_tracking_enabled; nel vecchio tracker è spento di default).
    'time_tracking' => env('TRACKER_TIME_TRACKING', true),

    // Scadenza automatica alla segnalazione (SLA): ore per priorità, usate solo
    // se la scadenza non viene indicata. Vuoto = nessuna scadenza automatica.
    // Esempio: [60 => 4, 50 => 8, 40 => 24, 30 => 72, 20 => 168].
    'due_hours_by_priority' => [],

    // Dopo quanti giorni senza modifiche un'anomalia aperta è «ferma»: riquadro
    // nella mia vista e avviso all'assegnatario (0 = mai).
    'stale_days' => 14,

    // Ruoli per cui la casella «privato» delle note è già spuntata
    // (default_bugnote_view_status del vecchio tracker, qui per ruolo), es. ['developer', 'manager'].
    'private_notes_by_default_roles' => [],

    // Disco degli allegati (config/filesystems.php): 'local' o 's3' (con AWS_* nel .env).
    'attachments_disk' => env('TRACKER_ATTACHMENTS_DISK', 'local'),
];
