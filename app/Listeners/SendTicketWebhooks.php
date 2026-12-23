<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\TicketActivity;
use App\Jobs\SendWebhook;
use App\Models\Webhook;

/**
 * A ogni evento sulle anomalie mette in coda i webhook interessati. Le
 * anomalie private e le note private non escono mai da Tracker; quelle dei
 * progetti privati solo dai webhook configurati per quel progetto.
 */
final class SendTicketWebhooks
{
    public function handle(TicketActivity $activity): void
    {
        // Una nota privata non esce mai; le modifiche salvate insieme sì, senza la nota.
        if ($activity->note !== null && $activity->note->is_private) {
            if ($activity->changes === []) {
                return;
            }
            $activity = $activity->withoutNote();
        }
        $event = $activity->event;
        $ticket = $activity->ticket->fresh(['project', 'status', 'handler', 'reporter']) ?? $activity->ticket;
        if ($ticket->is_private) {
            return;
        }

        $webhooks = Webhook::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('project_id')->orWhere('project_id', $ticket->project_id))->get()
            ->filter(fn (Webhook $w): bool => in_array($event, $w->events, true))
            // I progetti privati escono solo dai webhook scelti per quel progetto.
            ->filter(fn (Webhook $w): bool => $w->project_id !== null || ! $ticket->project->is_private);
        if ($webhooks->isEmpty()) {
            return;
        }

        $actor = $activity->actor->name !== '' ? $activity->actor->name : $activity->actor->username;
        $url = route('tickets.show', $ticket);
        $what = match ($event) {
            'ticket_created' => __('ha aperto'),
            'note_added' => __('ha commentato'),
            default => __('ha modificato'),
        };
        $payload = [
            'event' => $event,
            'issue' => [
                'id' => $ticket->id,
                'summary' => $ticket->summary,
                'project' => ['id' => $ticket->project->id, 'name' => $ticket->project->name],
                'status' => ['name' => $ticket->status->key, 'label' => $ticket->status->label()],
                'priority' => $ticket->priority,
                'handler' => $ticket->handler?->username,
                'reporter' => $ticket->reporter->username,
                'url' => $url,
            ],
            'actor' => $activity->actor->username,
            'changes' => array_keys($activity->changes),
            'note' => $activity->note !== null ? ['id' => $activity->note->id, 'text' => $activity->note->body] : null,
            'text' => sprintf('%s %s [%s %s] %s — %s', $actor, $what, $ticket->project->name, $ticket->displayId(), $ticket->summary, $url),
            'sent_at' => now()->toIso8601String(),
        ];

        foreach ($webhooks as $webhook) {
            SendWebhook::dispatch($webhook->id, $payload);
        }
    }
}
