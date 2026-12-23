<?php

/*
 * Situazione ticket: il cruscotto dei manager (permesso recap.view).
 * Decide quali ticket aperti finiscono in prima fila.
 */
return [
    // Giorni nello stesso stato dopo i quali un ticket è «fermo», per priorità.
    // Vale la soglia della priorità uguale o subito inferiore (60 immediata, 50 urgente, 40 alta).
    'max_days' => [60 => 1, 50 => 2, 40 => 4, 0 => 7],

    // Stati in cui il lavoro è finito e manca solo il rilascio: a pari urgenza vengono prima.
    'release_statuses' => ['ready_to_release'],

    // Cosa manca per andare avanti, per stato (chiavi di Gestisci → Stati e workflow).
    'next_steps' => [
        'new' => 'Da prendere in carico',
        'reopened' => 'Da riprendere in mano',
        'to_be_evaluated' => 'Va valutato',
        'to_be_confirmed' => 'Va confermato',
        'feedback' => 'Serve una risposta',
        'confirmed' => 'Da mettere in lavorazione',
        'assigned' => 'Da iniziare',
        'work_in_progress' => 'Da finire',
        'completed' => 'Da mandare in test',
        'ready_to_test' => 'Va provato',
        'ready_to_release' => 'Manca solo il rilascio',
    ],

    // Ticket mostrati in prima fila prima di «Mostra tutti».
    'rows' => 12,
];
