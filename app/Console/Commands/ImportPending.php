<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Import\LegacyImport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Lo avvia lo scheduler; si può anche lanciare a mano se lo scheduler è fermo.
 */
#[Signature('tracker:import-pending')]
#[Description('Esegue l\'import dal vecchio tracker chiesto durante l\'installazione')]
final class ImportPending extends Command
{
    public function handle(): int
    {
        ini_set('memory_limit', '1G');

        if (! LegacyImport::isPending() || ! LegacyImport::runPending()) {
            $this->components->info('Nessun import in attesa.');

            return self::SUCCESS;
        }

        $state = LegacyImport::state();
        if (($state['status'] ?? null) !== 'done') {
            $this->components->error('Import non riuscito: '.($state['error'] ?? 'sostituito da un altro tentativo'));

            return self::FAILURE;
        }
        $this->components->info('Import completato: Tracker è pronto.');

        return self::SUCCESS;
    }
}
