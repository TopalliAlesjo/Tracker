<?php

declare(strict_types=1);

namespace App\Support\Import;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/**
 * Collegamento al database del vecchio tracker indicato nell'installazione, in sola
 * lettura, e riepilogo di quello che contiene.
 *
 * @phpstan-type Source array{host: string, port: int, database: string, username: string, password: string}
 * @phpstan-type SourceStatus array{number: int, name: string|null, color: string|null, tickets: int}
 * @phpstan-type Analysis array{prefix: string, suffix: string, counts: array<string, int>, statuses: list<SourceStatus>, disk_files: int, missing_files: int}
 */
final class LegacySource
{
    /** @param  Source  $source */
    public static function connect(array $source): Connection
    {
        $base = (array) config('database.connections.legacy');
        config(['database.connections.legacy' => [
            ...$base, ...$source,
            'options' => [PDO::ATTR_TIMEOUT => 8] + (array) ($base['options'] ?? []),
        ]]);
        DB::purge('legacy');
        $connection = DB::connection('legacy');
        $connection->getPdo();

        // Anche con un utente che potrebbe scrivere, qui MySQL rifiuta ogni modifica.
        if (in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            $connection->statement('SET SESSION TRANSACTION READ ONLY');
        }

        return $connection;
    }

    /**
     * Prefisso e suffisso delle tabelle (config_inc.php permette di cambiarli).
     *
     * @return array{0: string, 1: string}
     */
    public static function tableNames(Connection $legacy): array
    {
        $schema = $legacy->getSchemaBuilder();
        $tables = $schema->getTableListing($schema->getCurrentSchemaName(), false);

        foreach ($tables as $table) {
            // Un nome lungo e tipico del vecchio tracker, confermato dalla tabella delle anomalie.
            if (preg_match('/^(.*)bug_relationship(.*)$/', (string) $table, $match) === 1 && in_array($match[1].'bug_text'.$match[2], $tables, true)) {
                return [$match[1], $match[2]];
            }
        }

        throw new RuntimeException(__('In questo database non ci sono le tabelle del vecchio tracker.'));
    }

    /** @return Analysis */
    public static function analyse(Connection $legacy, ?string $filesPath): array
    {
        [$prefix, $suffix] = self::tableNames($legacy);
        $importer = new LegacyImporter($legacy, $prefix, $suffix, $filesPath);
        $missing = $importer->missingTables();
        if ($missing !== []) {
            throw new RuntimeException(implode(' ', $missing));
        }

        [$names, $colors] = self::statusNames($legacy, $prefix.'config'.$suffix);
        $statuses = [];
        foreach ($legacy->table($importer->table('bug'))->selectRaw('status, COUNT(*) AS tickets')->groupBy('status')->orderBy('status')->get() as $row) {
            $name = $names[(int) $row->status] ?? null;
            $statuses[] = ['number' => (int) $row->status, 'name' => $name, 'color' => $name !== null ? ($colors[$name] ?? null) : null, 'tickets' => (int) $row->tickets];
        }

        [$diskFiles, $missingFiles] = $importer->diskFiles();

        return ['prefix' => $prefix, 'suffix' => $suffix, 'counts' => $importer->sourceCounts(), 'statuses' => $statuses, 'disk_files' => $diskFiles, 'missing_files' => $missingFiles];
    }

    /**
     * Nomi e colori degli stati, se cambiati dalle pagine di gestione del vecchio tracker
     * (quelli scritti in config_inc.php non sono nel database).
     *
     * @return array{0: array<int, string>, 1: array<string, string>}
     */
    private static function statusNames(Connection $legacy, string $table): array
    {
        if (! $legacy->getSchemaBuilder()->hasTable($table)) {
            return [[], []];
        }
        $values = $legacy->table($table)->whereIn('config_id', ['status_enum_string', 'status_colors'])
            ->where('project_id', 0)->where('user_id', 0)->pluck('value', 'config_id');

        $names = [];
        foreach (explode(',', (string) ($values['status_enum_string'] ?? '')) as $item) {
            if (preg_match('/^\s*(\d+):(.+)$/', $item, $match) === 1) {
                $names[(int) $match[1]] = trim($match[2]);
            }
        }
        $decoded = json_decode((string) ($values['status_colors'] ?? ''), true);
        $colors = array_filter(is_array($decoded) ? $decoded : [], fn ($color): bool => is_string($color) && preg_match('/^#[0-9a-f]{6}$/i', $color) === 1);

        /** @var array<string, string> $colors */
        return [$names, $colors];
    }
}
