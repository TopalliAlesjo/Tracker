<?php

declare(strict_types=1);

namespace App\Support\Install;

use App\Http\Controllers\SystemStatusController;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stato dell'installazione. Registrato come servizio "scoped": il risultato
 * viene letto una volta per richiesta.
 */
final class Installation
{
    private const string KEY = 'installed_at';

    private ?bool $complete = null;

    public function isComplete(): bool
    {
        return $this->complete ??= Schema::hasTable('settings') && Settings::get(self::KEY) !== null;
    }

    /**
     * Da chiamare dentro la transazione che crea l'amministratore: se due
     * installazioni partono insieme, il secondo inserimento fallisce sulla
     * chiave primaria e la sua transazione viene annullata.
     */
    public function markComplete(): void
    {
        DB::table('settings')->insert([
            'key' => self::KEY,
            'value' => now()->toIso8601String(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->complete = true;
    }

    /**
     * @return list<array{kind: string, label: string, ok: bool, detail: string}>
     */
    public function requirements(): array
    {
        $checks = [
            [
                'kind' => 'php',
                'label' => __('PHP 8.5 o successivo'),
                'ok' => version_compare(PHP_VERSION, '8.5.0', '>='),
                'detail' => PHP_VERSION,
            ],
        ];

        foreach (['pdo_mysql', 'intl', 'mbstring', 'fileinfo', 'zip'] as $extension) {
            $checks[] = [
                'kind' => 'extension',
                'label' => __('Estensione :name', ['name' => $extension]),
                'ok' => extension_loaded($extension),
                'detail' => extension_loaded($extension) ? __('presente') : __('mancante'),
            ];
        }

        foreach (['storage' => storage_path(), 'bootstrap/cache' => base_path('bootstrap/cache')] as $name => $path) {
            $checks[] = [
                'kind' => 'folder',
                'label' => __('Cartella :name scrivibile', ['name' => $name]),
                'ok' => is_writable($path),
                'detail' => $path,
            ];
        }

        try {
            DB::connection()->getPdo();
            $checks[] = ['kind' => 'database', 'label' => __('Connessione al database'), 'ok' => true, 'detail' => (string) config('database.default')];
        } catch (\Throwable $e) {
            report($e);
            $checks[] = ['kind' => 'database', 'label' => __('Connessione al database'), 'ok' => false, 'detail' => __('Controlla le variabili DB_* nel file .env.')];
        }

        return $checks;
    }

    /**
     * Gli stessi controlli riassunti per la prima pagina dell'installazione.
     *
     * @return list<array{icon: string, title: string, ok: bool, text: string, problems: list<string>}>
     */
    public function requirementGroups(): array
    {
        $groups = [];

        foreach ($this->requirements() as $check) {
            [$icon, $title, $text] = match (true) {
                $check['kind'] === 'php' => ['fa-code', 'PHP', __('Versione :version', ['version' => $check['detail']])],
                $check['kind'] === 'extension' => ['fa-puzzle-piece', __('Estensioni'), __('Tutte presenti')],
                $check['kind'] === 'folder' => ['fa-folder-open-o', __('Cartelle'), __('Scrivibili')],
                default => ['fa-database', 'Database', __('Collegato')],
            };
            $groups[$title] ??= ['icon' => $icon, 'title' => $title, 'ok' => true, 'text' => $text, 'problems' => []];
            if (! $check['ok']) {
                $groups[$title]['ok'] = false;
                $groups[$title]['text'] = __('Da sistemare');
                $groups[$title]['problems'][] = $check['label'].': '.$check['detail'];
            }
        }

        return array_values($groups);
    }

    /**
     * Cose che non impediscono l'installazione ma vanno sistemate prima di
     * mettere Tracker in produzione.
     *
     * @return list<array{label: string, text: string, command: string|null}>
     */
    public function advice(): array
    {
        $advice = [];

        try {
            $beat = Cache::get(SystemStatusController::HEARTBEAT);
            $running = $beat !== null && Carbon::parse((string) $beat)->diffInMinutes(now()) <= 5;
        } catch (\Throwable) {
            $running = false;
        }
        if (! $running) {
            $advice[] = ['label' => __('Attività programmate ferme'), 'text' => __('Servono per l\'import dal vecchio tracker, i riepiloghi e le pulizie. Avvia il servizio «scheduler» o questo comando (all\'avvio può volerci un minuto).'), 'command' => 'php artisan schedule:work'];
        }
        if (config('app.debug') && app()->isProduction()) {
            $advice[] = ['label' => __('Modalità debug accesa'), 'text' => __('In caso di errore mostra dettagli interni a chiunque: imposta APP_DEBUG=false nel file .env.'), 'command' => null];
        }
        if (! app()->isProduction()) {
            $advice[] = ['label' => __('Ambiente «:name»', ['name' => app()->environment()]), 'text' => __('Se questa è l\'installazione definitiva, nel file .env imposta APP_ENV=production e APP_DEBUG=false.'), 'command' => null];
        }
        if ((string) config('tracker.general.install_token') === '' && app()->isProduction()) {
            $advice[] = ['label' => __('Installazione aperta a chiunque'), 'text' => __('Finché non la completi, chi conosce l\'indirizzo può installare al posto tuo. Imposta TRACKER_INSTALL_TOKEN nel file .env.'), 'command' => null];
        }

        return $advice;
    }
}
