<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cancella i dati di servizio scaduti secondo config/tracker/retention.php.
 */
final class Cleanup extends Command
{
    protected $signature = 'tracker:cleanup {--dry-run : conta senza cancellare}';

    protected $description = 'Pulisce notifiche lette, riepiloghi, lavori falliti e registri vecchi';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $rules = [
            'notifiche lette' => ['notifications', 'read_notifications_days', fn ($q) => $q->whereNotNull('read_at'), 'created_at'],
            'notifiche non lette' => ['notifications', 'unread_notifications_days', fn ($q) => $q->whereNull('read_at'), 'created_at'],
            'voci di riepilogo' => ['notification_digest_items', 'digest_items_days', fn ($q) => $q, 'created_at'],
            'lavori falliti' => ['failed_jobs', 'failed_jobs_days', fn ($q) => $q, 'failed_at'],
            'righe del registro attività' => ['audit_log', 'audit_log_days', fn ($q) => $q, 'created_at'],
            'chiamate degli assistenti AI' => ['mcp_calls', 'mcp_calls_days', fn ($q) => $q, 'created_at'],
        ];

        foreach ($rules as $label => [$table, $key, $scope, $column]) {
            $days = (int) config("tracker.retention.$key", 0);
            if ($days <= 0 || ! Schema::hasTable($table)) {
                continue;
            }
            $query = $scope(DB::table($table))->where($column, '<', now()->subDays($days));
            $count = $dry ? $query->count() : $query->delete();
            $this->line(sprintf('%s %d %s (più vecchie di %d giorni)', $dry ? 'Da cancellare:' : 'Cancellate:', $count, $label, $days));
        }

        return self::SUCCESS;
    }
}
