<?php

/*
 * Notifiche. Ogni utente sceglie per ogni evento «subito» (email e campanella),
 * «riepilogo giornaliero» (email del giorno dopo e campanella), «solo in
 * Tracker» (campanella) o «mai» dalle preferenze; qui i valori iniziali.
 */
return [
    'enabled' => env('TRACKER_NOTIFICATIONS', true),

    'events' => [
        'mentioned' => ['label' => 'Mi menzionano con @', 'default' => 'immediate'],
        'assigned' => ['label' => 'Mi assegnano un ticket', 'default' => 'immediate'],
        'note_added' => ['label' => 'Nuova nota su un ticket che seguo', 'default' => 'digest'],
        'status_changed' => ['label' => 'Cambia lo stato di un ticket che seguo', 'default' => 'digest'],
        'ticket_created' => ['label' => 'Nuovo ticket nei miei progetti', 'default' => 'never'],
        'ticket_updated' => ['label' => 'Modifiche ai campi di un ticket che seguo', 'default' => 'app'],
        'stale' => ['label' => 'Un ticket assegnato a me è fermo da tempo', 'default' => 'app'],
    ],

    // Ora (fuso TRACKER_TIMEZONE) in cui parte il riepilogo giornaliero.
    'digest_time' => '08:00',
];
