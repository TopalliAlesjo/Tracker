<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\StatusType;
use App\Listeners\NotifyTicketParticipants;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Traits\Localizable;

/**
 * Avvisa l'assegnatario delle anomalie aperte ferme da stale_days giorni,
 * una volta per periodo di inattività (si riparte a ogni modifica).
 */
final class NotifyStaleTickets extends Command
{
    use Localizable;

    protected $signature = 'tracker:notify-stale';

    protected $description = 'Avvisa gli assegnatari delle anomalie ferme da troppo tempo';

    public function handle(): int
    {
        $days = (int) config('tracker.fields.stale_days', 14);
        if ($days <= 0 || ! config('tracker.notifications.enabled')) {
            return self::SUCCESS;
        }

        $sent = 0;
        Ticket::query()
            ->whereNotNull('handler_id')
            ->where('updated_at', '<', now()->subDays($days))
            ->where(fn (Builder $q) => $q->whereNull('stale_notified_at')->orWhereColumn('stale_notified_at', '<', 'updated_at'))
            ->whereHas('status', fn (Builder $s) => $s->where('type', StatusType::Open->value))
            ->with(['project', 'status', 'handler'])
            ->chunkById(200, function ($tickets) use ($days, &$sent): void {
                foreach ($tickets as $ticket) {
                    $handler = $ticket->handler;
                    if ($handler instanceof User && $handler->is_active && ProjectPermissions::canViewTicket($handler, $ticket)) {
                        NotifyTicketParticipants::deliver($handler, $ticket, 'stale', $this->withLocale($handler->preferredLocale(), fn (): string => __('Nessuna modifica da più di :days giorni', ['days' => $days])), (string) config('app.name'));
                        $sent++;
                    }
                    // Senza toccare updated_at: l'avviso non conta come modifica.
                    DB::table('tickets')->where('id', $ticket->id)->update(['stale_notified_at' => now()]);
                }
            });

        $this->info("Avvisi inviati: $sent");

        return self::SUCCESS;
    }
}
