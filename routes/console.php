<?php

use App\Http\Controllers\SystemStatusController;
use App\Support\Import\LegacyImport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Import dal vecchio tracker chiesto durante l'installazione: dura quanto serve, senza
// i limiti di tempo di una pagina o della coda.
Schedule::command('tracker:import-pending')->everyMinute()->runInBackground()
    ->when(fn (): bool => LegacyImport::isPending());

// Elimina i token MCP scaduti da più di una settimana.
Schedule::command('sanctum:prune-expired --hours=168')->daily();

// Riepilogo giornaliero delle notifiche (config/tracker/notifications.php).
Schedule::command('tracker:send-digest')
    ->dailyAt((string) config('tracker.notifications.digest_time', '08:00'))
    ->timezone((string) config('tracker.general.timezone', 'Europe/Rome'))
    ->withoutOverlapping();

// Immagini incollate nell'editor e mai salvate.
Schedule::command('tracker:prune-uploads')->daily();

// Avvisa gli assegnatari delle anomalie ferme (tracker.fields.stale_days).
Schedule::command('tracker:notify-stale')->dailyAt('07:30')
    ->timezone((string) config('tracker.general.timezone', 'Europe/Rome'))
    ->withoutOverlapping();

// Battito dello scheduler, mostrato in Gestisci → Stato del sistema.
Schedule::call(fn () => Cache::forever(SystemStatusController::HEARTBEAT, now()->toIso8601String()))
    ->everyMinute()->name('tracker:heartbeat');

// Dati di servizio scaduti (config/tracker/retention.php).
Schedule::command('tracker:cleanup')->dailyAt('03:30')
    ->timezone((string) config('tracker.general.timezone', 'Europe/Rome'))
    ->withoutOverlapping();
