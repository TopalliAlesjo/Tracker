<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Import\LegacyImporter;
use App\Support\Import\LegacySource;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Importa i dati dal vecchio tracker. Connessione «legacy» in config/database.php (LEGACY_DB_* nel .env).
 */
#[Signature('tracker:import
    {--connection=legacy : Connessione al database del vecchio tracker}
    {--prefix= : Prefisso delle tabelle del vecchio tracker (vuoto: lo riconosce da solo)}
    {--suffix= : Suffisso delle tabelle del vecchio tracker (vuoto: lo riconosce da solo)}
    {--files= : Cartella degli allegati del vecchio tracker (se salvati su disco)}
    {--dry-run : Controlla e conta, senza scrivere nulla}
    {--force : Non chiedere conferma}')]
#[Description('Importa utenti, progetti, ticket, note, cronologia e allegati dal vecchio tracker')]
final class ImportLegacy extends Command
{
    public function handle(): int
    {
        try {
            $legacy = DB::connection((string) $this->option('connection'));
            $legacy->getPdo();
            [$prefix, $suffix] = $this->option('prefix') === null && $this->option('suffix') === null
                ? LegacySource::tableNames($legacy)
                : [(string) $this->option('prefix'), (string) $this->option('suffix')];
        } catch (Throwable $e) {
            $this->components->error('Connessione al vecchio tracker non riuscita: '.$e->getMessage());

            return self::FAILURE;
        }

        $files = $this->option('files');
        $importer = new LegacyImporter(
            $legacy,
            $prefix,
            $suffix,
            is_string($files) && $files !== '' ? $files : null,
            (bool) $this->option('dry-run'),
            fn (string $message) => $this->components->task($message),
        );

        $errors = $importer->check();
        foreach ($errors as $error) {
            $this->components->error($error);
        }
        if ($errors !== []) {
            return self::FAILURE;
        }

        $this->components->info('Dati nel vecchio tracker:');
        $this->table(['Tabella', 'Righe'], collect($importer->sourceCounts())->map(fn ($n, $t) => [$t, $n])->values()->all());

        if ($this->option('dry-run')) {
            $this->components->info('Controllo superato. Nessun dato scritto (--dry-run).');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Importare nel database di Tracker «'.DB::connection()->getDatabaseName().'»? Ticket e note con lo stesso numero vengono sovrascritti.')) {
            return self::FAILURE;
        }

        $importer->run();

        $this->newLine();
        $this->components->info('Importazione completata.');
        $this->table(['Cosa', 'Quanti'], collect($importer->counts)->map(fn ($n, $k) => [$k, $n])->values()->all());

        foreach (array_slice($importer->warnings, 0, 200) as $warning) {
            $this->components->warn($warning);
        }
        if (count($importer->warnings) > 200) {
            $this->components->warn('…e altri '.(count($importer->warnings) - 200).' avvisi.');
        }

        return self::SUCCESS;
    }
}
