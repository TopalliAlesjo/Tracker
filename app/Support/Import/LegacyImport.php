<?php

declare(strict_types=1);

namespace App\Support\Import;

use App\Models\Status;
use App\Support\Install\Installation;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Import dal vecchio tracker chiesto durante l'installazione. Può durare più di una
 * pagina web (o di un lavoro in coda): lo esegue lo scheduler con
 * «tracker:import-pending», e lo stato sta nella tabella settings.
 *
 * L'installazione risulta completa solo alla fine: ticket e note mantengono il
 * loro numero, quindi nessuno deve crearne di nuovi mentre si copiano.
 *
 * @phpstan-type SourceConfig array{host: string, port: int, database: string, username: string, password: string, prefix: string, suffix: string, files: string|null}
 * @phpstan-type State array{status: string, run: string, source: SourceConfig|null, status_map: array<int, string>, admin_id: int, phase: string, counts: array<string, int>, warnings: list<string>, warnings_total: int, error: string|null, updated_at: string}
 */
final class LegacyImport
{
    private const KEY = 'legacy.import';

    /** Dopo questi minuti senza progressi l'import si considera interrotto. */
    private const STALE_MINUTES = 15;

    /** Avvisi conservati per il resoconto (la colonna del database ha un limite). */
    private const MAX_WARNINGS = 100;

    /** @return State|null */
    public static function state(): ?array
    {
        return self::decode(Settings::get(self::KEY));
    }

    public static function isPending(): bool
    {
        try {
            return (self::state()['status'] ?? null) === 'pending';
        } catch (Throwable) {
            return false;
        }
    }

    /** @param  State  $state */
    public static function isStale(array $state): bool
    {
        return $state['status'] === 'running' && Carbon::parse($state['updated_at'])->diffInMinutes(now()) >= self::STALE_MINUTES;
    }

    /**
     * @param  SourceConfig  $source
     * @param  array<int, string>  $statusMap  numero dello stato del vecchio tracker → chiave in Tracker
     */
    public static function request(array $source, array $statusMap, int $adminId): void
    {
        $source['password'] = Crypt::encryptString($source['password']);
        self::write([
            'status' => 'pending', 'run' => Str::random(16), 'source' => $source, 'status_map' => $statusMap, 'admin_id' => $adminId,
            'phase' => '', 'counts' => [], 'warnings' => [], 'warnings_total' => 0, 'error' => null, 'updated_at' => now()->toIso8601String(),
        ]);
    }

    /** Rinuncia all'import e apre Tracker con quello che c'è. */
    public static function skip(): void
    {
        DB::transaction(function (): void {
            Settings::getForUpdate(self::KEY);
            self::write(['status' => 'skipped', 'run' => '', 'source' => null] + (self::state() ?? throw new RuntimeException(__('Nessun import.'))));
            self::completeInstallation();
        });
    }

    /** Esegue l'import in attesa, se c'è. */
    public static function runPending(): bool
    {
        $state = DB::transaction(function (): ?array {
            $state = self::decode(Settings::getForUpdate(self::KEY));
            if ($state === null || $state['status'] !== 'pending' || $state['source'] === null) {
                return null;
            }
            $state = ['status' => 'running', 'phase' => __('Collegamento al vecchio tracker…'), 'updated_at' => now()->toIso8601String()] + $state;
            self::write($state);

            return $state;
        });
        if ($state === null) {
            return false;
        }

        try {
            $importer = self::importer($state);
            if (($errors = $importer->check()) !== []) {
                throw new RuntimeException(implode(' ', $errors));
            }
            $importer->run();
            self::finish($state, $importer);
        } catch (Throwable $e) {
            report($e);
            self::update($state['run'], ['status' => 'failed', 'error' => Str::limit($e->getMessage(), 500)], false);
        }

        return true;
    }

    /** @param  State  $state */
    private static function importer(array $state): LegacyImporter
    {
        $source = $state['source'] ?? throw new RuntimeException(__('Dati del vecchio tracker mancanti.'));
        $legacy = LegacySource::connect([
            'host' => $source['host'], 'port' => $source['port'], 'database' => $source['database'],
            'username' => $source['username'], 'password' => Crypt::decryptString($source['password']),
        ]);

        $ids = Status::query()->pluck('id', 'key');
        $map = [];
        foreach ($state['status_map'] as $number => $key) {
            if (isset($ids[$key])) {
                $map[(int) $number] = (int) $ids[$key];
            }
        }

        $last = 0.0;
        $phase = '';

        return new LegacyImporter(
            $legacy, $source['prefix'], $source['suffix'], $source['files'],
            progress: function (string $message) use ($state, &$phase, &$last): void {
                $phase = $message;
                $last = microtime(true);
                self::update($state['run'], ['phase' => $message]);
            },
            statusMap: $map,
            keepUserId: $state['admin_id'],
            tick: function (array $counts) use ($state, &$phase, &$last): void {
                if (microtime(true) - $last >= 2) {
                    $last = microtime(true);
                    self::update($state['run'], ['phase' => $phase, 'counts' => $counts]);
                }
            },
        );
    }

    /** @param  State  $state */
    private static function finish(array $state, LegacyImporter $importer): void
    {
        DB::transaction(function () use ($state, $importer): void {
            self::update($state['run'], [
                'status' => 'done', 'phase' => '', 'counts' => $importer->counts, 'error' => null,
                'warnings' => array_map(fn (string $w): string => Str::limit($w, 250), array_slice($importer->warnings, 0, self::MAX_WARNINGS)),
                'warnings_total' => count($importer->warnings),
                // Le credenziali del vecchio tracker non servono più.
                'source' => null,
            ]);
            self::completeInstallation();
        });
    }

    private static function completeInstallation(): void
    {
        $installation = app(Installation::class);
        if (! $installation->isComplete()) {
            $installation->markComplete();
        }
    }

    /**
     * @param  array<string, mixed>  $changes
     * @param  bool  $strict  interrompe l'import se nel frattempo ne è partito un altro
     */
    private static function update(string $run, array $changes, bool $strict = true): void
    {
        DB::transaction(function () use ($run, $changes, $strict): void {
            $state = self::decode(Settings::getForUpdate(self::KEY));
            if ($state === null || $state['run'] !== $run) {
                if ($strict) {
                    throw new RuntimeException(__('Import sostituito da un altro tentativo.'));
                }

                return;
            }
            self::write([...$changes, 'updated_at' => now()->toIso8601String()] + $state);
        });
    }

    /** @param  array<string, mixed>  $state */
    private static function write(array $state): void
    {
        Settings::put(self::KEY, (string) json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /** @return State|null */
    private static function decode(?string $value): ?array
    {
        $state = $value === null ? null : json_decode($value, true);

        /** @var State|null $state */
        return is_array($state) ? $state : null;
    }
}
