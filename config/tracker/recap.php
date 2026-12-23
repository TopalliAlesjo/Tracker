<?php

/*
 * Recap: ticket completati, da testare e da rilasciare, ordinati per attesa
 * nello stato (come la pagina recap personalizzata del vecchio tracker).
 */
return [
    // Chiavi degli stati inclusi (vedi Gestisci → Stati e workflow).
    'statuses' => ['completed', 'ready_to_test', 'ready_to_release'],

    // Oltre questi giorni nello stesso stato il ticket è segnalato come in attesa.
    'stale_days' => 7,
];
