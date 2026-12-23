<?php

declare(strict_types=1);

namespace App\Support\Statuses;

/**
 * Funzioni di Tracker legate a uno stato preciso (tramite la sua chiave):
 * l'editor le mostra, così chi lo cambia o lo disattiva sa che cosa tocca.
 */
final class AutomaticUse
{
    /**
     * @return list<string>
     */
    public static function of(string $key): array
    {
        $uses = [];

        if ($key === 'assigned') {
            $uses[] = __('Quando un\'anomalia viene assegnata a qualcuno, Tracker la porta qui da solo (se era in uno stato precedente).');
        }

        if ($key === 'feedback') {
            $uses[] = __('Il pulsante «Riapri» riporta qui un\'anomalia risolta o chiusa, se il passaggio è previsto; altrimenti usa il primo stato aperto raggiungibile.');
        }

        if ($key !== '' && $key === (string) config('tracker.git.fix_status')) {
            $uses[] = __('I commit che risolvono un\'anomalia («fixes #123») la portano qui.');
        }

        if (in_array($key, (array) config('tracker.recap.statuses', []), true)) {
            $uses[] = __('Le anomalie in questo stato compaiono nel «Recap ticket».');
        }

        return $uses;
    }
}
