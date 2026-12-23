<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Ticket;
use App\Models\User;
use App\Notifications\DailyDigest;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Invia a ciascun utente il riepilogo delle novità accumulate e le svuota.
 * Pianificato ogni giorno all'ora di config/tracker/notifications.php.
 */
#[Signature('tracker:send-digest')]
#[Description('Invia il riepilogo giornaliero delle notifiche')]
final class SendNotificationDigest extends Command
{
    public function handle(): int
    {
        $sent = 0;
        $userIds = DB::table('notification_digest_items')->distinct()->pluck('user_id');

        foreach ($userIds as $userId) {
            $user = User::query()->find((int) $userId);
            $items = DB::table('notification_digest_items')->where('user_id', $userId)->orderBy('id')->get();
            $maxId = (int) $items->max('id');

            if ($user !== null && $user->is_active) {
                $tickets = [];

                foreach ($items->groupBy('ticket_id') as $ticketId => $rows) {
                    $ticket = Ticket::query()->with('project')->find((int) $ticketId);

                    if ($ticket === null || ! ProjectPermissions::canViewTicket($user, $ticket)) {
                        continue;
                    }

                    $tickets[] = [
                        'ticket_id' => $ticket->id,
                        'ticket_summary' => $ticket->summary,
                        'project' => $ticket->project->name,
                        'lines' => array_values(array_unique($rows->pluck('summary')->map(fn ($s) => (string) $s)->all())),
                    ];
                }

                if ($tickets !== []) {
                    $user->notify(new DailyDigest($tickets));
                    $sent++;
                }
            }

            DB::table('notification_digest_items')->where('user_id', $userId)->where('id', '<=', $maxId)->delete();
        }

        $this->components->info("Riepiloghi inviati: $sent.");

        return self::SUCCESS;
    }
}
