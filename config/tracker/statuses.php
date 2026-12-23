<?php

/*
 * Insiemi di stati proposti durante l'installazione.
 *
 * Questi valori servono solo come punto di partenza: dopo l'installazione gli
 * stati vivono nel database e si gestiscono da Gestisci → Stati e workflow.
 * Modificare questo file non cambia gli stati di un'installazione esistente.
 *
 * Per ogni stato:
 * - chiave       identificativo stabile (minuscole, cifre, underscore)
 * - label        nome per lingua (config/tracker/general.php → locales)
 * - color        colore esadecimale #rrggbb
 * - type         open | resolved | closed
 * - initial      true per lo stato assegnato ai nuovi ticket (uno solo)
 * - legacy_id    numero dello stato nel vecchio tracker, usato dall'import dei dati
 * - set_by       ruoli che possono portare un ticket in questo stato
 * - next         stati raggiungibili da questo
 *
 * Dopo una modifica: php artisan tracker:check-config
 */

$staff = ['developer', 'manager', 'administrator'];
$managers = ['manager', 'administrator'];

return [
    'default_preset' => 'tracker_completo',

    'presets' => [
        'tracker_completo' => [
            'label' => 'Stati completi',
            'statuses' => [
                'documentation' => [
                    'label' => ['it' => 'Documentazione', 'en' => 'Documentation'],
                    'color' => '#ffe118',
                    'type' => 'open',
                    'legacy_id' => 1,
                    'set_by' => $staff,
                    'next' => ['closed'],
                ],
                'to_be_evaluated' => [
                    'label' => ['it' => 'In Attesa Valutazione', 'en' => 'To be evaluated'],
                    'color' => '#c4ff00',
                    'type' => 'open',
                    'legacy_id' => 9,
                    'set_by' => $staff,
                    'next' => ['to_be_confirmed', 'feedback', 'assigned', 'suspended', 'closed'],
                ],
                'new' => [
                    'label' => ['it' => 'Nuovo', 'en' => 'New'],
                    'color' => '#fcbdbd',
                    'type' => 'open',
                    'initial' => true,
                    'legacy_id' => 10,
                    'set_by' => ['reporter', 'updater', ...$staff],
                    'next' => ['documentation', 'to_be_evaluated', 'to_be_confirmed', 'feedback', 'assigned', 'suspended', 'closed'],
                ],
                'to_be_confirmed' => [
                    'label' => ['it' => 'In Attesa Conferma', 'en' => 'To be confirmed'],
                    'color' => '#ffa500',
                    'type' => 'open',
                    'legacy_id' => 11,
                    'set_by' => $staff,
                    'next' => ['confirmed', 'feedback', 'suspended', 'closed'],
                ],
                'feedback' => [
                    'label' => ['it' => 'feedback', 'en' => 'Feedback'],
                    'color' => '#a160ff',
                    'type' => 'open',
                    'legacy_id' => 20,
                    'set_by' => $staff,
                    'next' => ['new', 'to_be_evaluated', 'assigned', 'closed'],
                ],
                'reopened' => [
                    'label' => ['it' => 'Riaperta', 'en' => 'Reopened'],
                    'color' => '#ffcd85',
                    'type' => 'open',
                    'legacy_id' => 30,
                    'set_by' => ['reporter', 'updater', ...$staff],
                    'next' => ['assigned', 'work_in_progress', 'feedback'],
                ],
                'assigned' => [
                    'label' => ['it' => 'assegnata', 'en' => 'Assigned'],
                    'color' => '#c8c8ff',
                    'type' => 'open',
                    'legacy_id' => 50,
                    'set_by' => $staff,
                    'next' => ['work_in_progress', 'feedback', 'suspended'],
                ],
                'confirmed' => [
                    'label' => ['it' => 'Confermata', 'en' => 'Confirmed'],
                    'color' => '#ee41e6',
                    'type' => 'open',
                    'legacy_id' => 51,
                    'set_by' => $staff,
                    'next' => ['assigned', 'work_in_progress', 'suspended'],
                ],
                'ready_to_test' => [
                    'label' => ['it' => 'Da Testare', 'en' => 'Ready to test'],
                    'color' => '#ace7ae',
                    'type' => 'open',
                    'legacy_id' => 60,
                    'set_by' => $staff,
                    'next' => ['ready_to_release', 'reopened'],
                ],
                'work_in_progress' => [
                    'label' => ['it' => 'Sviluppo in corso', 'en' => 'Work in progress'],
                    'color' => '#00bfff',
                    'type' => 'open',
                    'legacy_id' => 70,
                    'set_by' => $staff,
                    'next' => ['completed', 'feedback', 'suspended'],
                ],
                'completed' => [
                    'label' => ['it' => 'Completato', 'en' => 'Completed'],
                    'color' => '#0060a0',
                    'type' => 'open',
                    'legacy_id' => 71,
                    'set_by' => $staff,
                    'next' => ['ready_to_test', 'work_in_progress'],
                ],
                'ready_to_release' => [
                    'label' => ['it' => 'Da Rilasciare', 'en' => 'Ready to release'],
                    'color' => '#00ff00',
                    'type' => 'open',
                    'legacy_id' => 75,
                    'set_by' => $managers,
                    'next' => ['released', 'reopened'],
                ],
                'released' => [
                    'label' => ['it' => 'Rilasciata', 'en' => 'Released'],
                    'color' => '#009f82',
                    'type' => 'resolved',
                    'legacy_id' => 80,
                    'set_by' => $managers,
                    'next' => ['closed', 'reopened'],
                ],
                'suspended' => [
                    'label' => ['it' => 'Sospesa', 'en' => 'Suspended'],
                    'color' => '#ff0000',
                    'type' => 'resolved',
                    'legacy_id' => 81,
                    'set_by' => $staff,
                    'next' => ['reopened', 'closed'],
                ],
                'closed' => [
                    'label' => ['it' => 'chiusa', 'en' => 'Closed'],
                    'color' => '#c9ccc4',
                    'type' => 'closed',
                    'legacy_id' => 90,
                    'set_by' => $managers,
                    'next' => ['reopened'],
                ],
            ],
        ],

        // Installazione del vecchio tracker mai personalizzata: stessi sette stati e numeri.
        'tracker_standard' => [
            'label' => 'Stati standard',
            'statuses' => [
                'new' => [
                    'label' => ['it' => 'Nuovo', 'en' => 'New'],
                    'color' => '#fcbdbd',
                    'type' => 'open',
                    'initial' => true,
                    'legacy_id' => 10,
                    'set_by' => ['reporter', 'updater', ...$staff],
                    'next' => ['feedback', 'acknowledged', 'confirmed', 'assigned', 'resolved', 'closed'],
                ],
                'feedback' => [
                    'label' => ['it' => 'Feedback', 'en' => 'Feedback'],
                    'color' => '#e3b7eb',
                    'type' => 'open',
                    'legacy_id' => 20,
                    // Chi ha segnalato e chi riapre riportano qui l'anomalia.
                    'set_by' => ['reporter', 'updater', ...$staff],
                    'next' => ['new', 'acknowledged', 'confirmed', 'assigned', 'resolved', 'closed'],
                ],
                'acknowledged' => [
                    'label' => ['it' => 'Preso in carico', 'en' => 'Acknowledged'],
                    'color' => '#ffcd85',
                    'type' => 'open',
                    'legacy_id' => 30,
                    'set_by' => $staff,
                    'next' => ['feedback', 'confirmed', 'assigned', 'resolved', 'closed'],
                ],
                'confirmed' => [
                    'label' => ['it' => 'Confermato', 'en' => 'Confirmed'],
                    'color' => '#fff494',
                    'type' => 'open',
                    'legacy_id' => 40,
                    'set_by' => $staff,
                    'next' => ['feedback', 'assigned', 'resolved', 'closed'],
                ],
                'assigned' => [
                    'label' => ['it' => 'Assegnato', 'en' => 'Assigned'],
                    'color' => '#c2dfff',
                    'type' => 'open',
                    'legacy_id' => 50,
                    'set_by' => $staff,
                    'next' => ['feedback', 'acknowledged', 'confirmed', 'resolved', 'closed'],
                ],
                'resolved' => [
                    'label' => ['it' => 'Risolto', 'en' => 'Resolved'],
                    'color' => '#d2f5b0',
                    'type' => 'resolved',
                    'legacy_id' => 80,
                    'set_by' => $staff,
                    'next' => ['feedback', 'assigned', 'closed'],
                ],
                'closed' => [
                    'label' => ['it' => 'Chiuso', 'en' => 'Closed'],
                    'color' => '#c9ccc4',
                    'type' => 'closed',
                    'legacy_id' => 90,
                    'set_by' => $managers,
                    'next' => ['feedback', 'assigned'],
                ],
            ],
        ],
    ],
];
