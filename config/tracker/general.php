<?php

return [
    // Dopo questi secondi senza attività le pagine con una nota in scrittura
    // avvisano che la sessione sta per scadere ($g_session_expiry_warning_seconds).
    'session_expiry_warning_seconds' => 20 * 60,

    // Lingue dell'interfaccia e dei nomi degli stati. La prima è quella dei testi nel
    // codice; per le altre serve lang/<codice>.json (vedi docs/LINGUE.md).
    'locales' => [
        'it' => 'Italiano',
        'en' => 'English',
    ],

    // Lingua di chi non ne ha scelta una. Quella salvata da Gestisci → Impostazioni vale di più.
    'locale' => env('APP_LOCALE', 'it'),

    // Se valorizzato, l'installazione via web chiede questo codice prima di
    // procedere. Consigliato quando l'app è raggiungibile da internet prima
    // dell'installazione.
    'install_token' => env('TRACKER_INSTALL_TOKEN'),

    // true = ignora indirizzo, fuso orario ed email salvati da Gestisci →
    // Impostazioni e usa solo il file .env (per rientrare dopo un valore sbagliato).
    'settings_from_env' => (bool) env('TRACKER_SETTINGS_FROM_ENV', false),

    // Fuso orario in cui mostrare date e ore. Nel database sono salvate in UTC.
    'timezone' => env('TRACKER_TIMEZONE', 'Europe/Rome'),

    // Ruolo assegnato all'utente creato durante l'installazione.
    'install_role' => 'administrator',
];
