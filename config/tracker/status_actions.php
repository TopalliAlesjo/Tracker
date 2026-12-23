<?php

/*
 * Titolo della pagina «Cambia stato» e testo del pulsante per ogni stato
 * (chiave dello stato), come $s_<stato>_bug_title / _bug_button del vecchio tracker
 * (config/custom_strings_inc.php e lang/strings_italian.txt).
 * Gli stati non elencati usano il loro nome.
 */
return [
    'documentation' => ['Ticket di documentazione', 'Ticket di documentazione'],
    'to_be_evaluated' => ['Ticket In attesa di Valutazione', 'Ticket In attesa di Valutazione'],
    'new' => ['Nuova anomalia', 'Nuova'],
    'to_be_confirmed' => ['Ticket In attesa di conferma', 'Ticket In attesa di conferma'],
    'feedback' => ['Poni in discussione anomalia', 'Poni in discussione'],
    'reopened' => ['Riapri Segnalazione', 'Riapri'],
    'assigned' => ['Assegna anomalia', 'Assegna'],
    'confirmed' => ['Ticket Confermato da cliente', 'Ticket Confermato da cliente'],
    'ready_to_test' => ['Pronto ad essere testato', 'Ticket in attesa di test'],
    'work_in_progress' => ['Marchia Segnalazione in Work In Progress', 'Work in progress'],
    'completed' => ['Sviluppo Completato', 'Sviluppo Completato'],
    'ready_to_release' => ['Pronto ad essere rilasciato', 'Ticket in attesa di Rilascio'],
    'released' => ['Rilascia Segnalazione', 'Segnalazione Rilasciata'],
    'suspended' => ['Sospendi Segnalazione', 'Sospendi'],
    'closed' => ['Chiusura anomalia', 'Chiudi'],
];
