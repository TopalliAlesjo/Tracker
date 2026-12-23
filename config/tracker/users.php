<?php

/*
 * Creazione degli utenti dal pannello Gestisci → Utenti.
 *
 * Il tipo scelto alla creazione precompila il modulo; ogni valore si può poi
 * cambiare utente per utente.
 */
return [
    'types' => [
        // Personale interno: vede tutti i progetti, le note private dipendono dal ruolo.
        'internal' => [
            'label' => 'Interno',
            'role' => 'developer',
            'all_projects' => true,
        ],
        // Cliente: vede solo i progetti che gli assegni.
        'client' => [
            'label' => 'Cliente',
            'role' => 'reporter',
            'all_projects' => false,
            // Valori proposti quando gli si assegna un progetto.
            'can_view_private_notes' => false,
            'only_own_tickets' => false,
        ],
    ],

    // Lunghezza della password generata alla creazione o al reset.
    'generated_password_length' => 16,

    // Quanti utenti suggerire scrivendo «@» in una nota.
    'mention_suggestions' => 8,

    // Ruoli che devono attivare la verifica in due passaggi (TOTP) prima di
    // usare Tracker, es. ['administrator', 'manager']. Gli altri possono
    // attivarla da Account → Verifica in due passaggi.
    'two_factor_required_roles' => [],
];
