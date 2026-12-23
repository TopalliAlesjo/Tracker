<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Enums\StatusType;
use App\Models\Attachment;
use App\Models\Status;
use App\Models\TicketHistory;
use App\Models\TicketNote;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Eventi della timeline della mia vista (core/timeline_api.php del vecchio tracker),
 * ricavati dalla cronologia delle anomalie visibili all'utente.
 */
final class Timeline
{
    public const MAX_EVENTS = 50;

    /**
     * @return list<array{icon: string, text: string, user: User|null, ticket_id: int, ticket_title: string, other: string|null, other_user: User|null, at: Carbon}>
     */
    public static function events(User $user, Carbon $from, Carbon $to, ?int $limit): array
    {
        $statuses = Status::query()->get()->keyBy('key');

        $rows = TicketHistory::query()
            ->whereIn('ticket_id', ProjectPermissions::visibleTickets($user)->select('tickets.id'))
            ->whereIn('field', ['created', 'note_added', 'handler_id', 'status', 'tag_added', 'tag_removed', 'file_added', 'file_deleted', 'monitor_added', 'monitor_removed'])
            ->whereBetween('created_at', [$from, $to])
            ->with(['user', 'ticket.status', 'ticket.project'])
            ->orderByDesc('created_at')->orderByDesc('id')
            // I cambi di stato intermedi non diventano eventi: si legge qualche riga in più.
            ->when($limit !== null, fn ($q) => $q->limit((int) $limit * 4))
            ->get();
        $rows = self::withoutPrivateNotes($user, $rows);

        $handlers = User::query()->whereIn('username', $rows->where('field', 'handler_id')->pluck('new_value')->filter())->get()->keyBy('username');

        $events = [];
        foreach ($rows as $row) {
            $event = self::describe($row, $statuses, $handlers);
            if ($event !== null) {
                $events[] = $event;
            }
            if ($limit !== null && count($events) >= $limit) {
                break;
            }
        }

        return $events;
    }

    /**
     * Toglie gli eventi che rivelano note private (e i nomi dei loro allegati) a
     * chi non può leggerle, come history_api.php del vecchio tracker. Di un file eliminato
     * non si sa più se era di una nota privata: lo vede solo chi l'ha eliminato.
     *
     * @param  EloquentCollection<int, TicketHistory>  $rows
     * @return EloquentCollection<int, TicketHistory>
     */
    private static function withoutPrivateNotes(User $user, EloquentCollection $rows): EloquentCollection
    {
        $hidden = $rows->filter(fn (TicketHistory $row): bool => in_array($row->field, ['note_added', 'file_added', 'file_deleted'], true)
            && $row->user_id !== $user->id && $row->ticket !== null && ! ProjectPermissions::canViewPrivateNotes($user, $row->ticket->project));
        if ($hidden->isEmpty()) {
            return $rows;
        }

        $readable = fn ($q) => $q->where('is_private', false)->orWhere('user_id', $user->id);
        $notes = TicketNote::query()->whereIn('id', $hidden->where('field', 'note_added')->map(fn (TicketHistory $row): int => (int) ltrim((string) $row->new_value, '~')))
            ->where($readable)->pluck('id')->flip();
        $files = Attachment::query()->whereIn('ticket_id', $hidden->where('field', 'file_added')->pluck('ticket_id'))
            ->where(fn ($q) => $q->whereNull('note_id')->orWhereHas('note', fn ($n) => $n->where($readable)))
            ->get(['ticket_id', 'filename'])->mapWithKeys(fn (Attachment $a): array => [$a->ticket_id.'/'.$a->filename => true]);

        $drop = $hidden->reject(fn (TicketHistory $row): bool => match ($row->field) {
            'note_added' => $notes->has((int) ltrim((string) $row->new_value, '~')),
            'file_added' => $files->has($row->ticket_id.'/'.$row->new_value),
            default => false,
        })->pluck('id')->flip();

        return $rows->reject(fn (TicketHistory $row): bool => $drop->has($row->id))->values();
    }

    /**
     * @param  Collection<string, Status>  $statuses
     * @param  Collection<string, User>  $handlers
     * @return array{icon: string, text: string, user: User|null, ticket_id: int, ticket_title: string, other: string|null, other_user: User|null, at: Carbon}|null
     */
    private static function describe(TicketHistory $row, Collection $statuses, Collection $handlers): ?array
    {
        $other = null;
        $otherUser = null;

        [$icon, $text] = match ($row->field) {
            'created' => ['fa-plus', 'created'],
            'note_added' => ['fa-comment-o', 'note'],
            'tag_added' => ['fa-tag', 'tagged'],
            'tag_removed' => ['fa-tag', 'untagged'],
            'file_added' => ['fa-file-o', 'file_added'],
            'file_deleted' => ['fa-file-o', 'file_deleted'],
            'monitor_added' => ['fa-eye', 'monitor'],
            'monitor_removed' => ['fa-eye', 'unmonitor'],
            'handler_id' => match (true) {
                $row->new_value === null => ['fa-flag-o', 'unassigned'],
                $row->new_value === $row->user?->username => ['fa-flag-o', 'assigned_self'],
                default => ['fa-hand-o-right', 'assigned'],
            },
            'status' => self::statusEvent($statuses->get((string) $row->old_value), $statuses->get((string) $row->new_value)),
            default => [null, null],
        };

        if ($icon === null || $text === null) {
            return null;
        }

        if (in_array($row->field, ['tag_added', 'file_added', 'monitor_added'], true)) {
            $other = $row->new_value;
        } elseif (in_array($row->field, ['tag_removed', 'file_deleted', 'monitor_removed'], true)) {
            $other = $row->old_value;
        } elseif ($text === 'assigned') {
            $otherUser = $handlers->get((string) $row->new_value);
            $other = $row->new_value;
        }

        $ticket = $row->ticket;

        return [
            'icon' => $icon,
            'text' => $text,
            'user' => $row->user,
            'ticket_id' => $row->ticket_id,
            'ticket_title' => $ticket !== null ? '['.$ticket->status->label().'] '.$ticket->summary : '',
            'other' => $other,
            'other_user' => $otherUser,
            'at' => $row->created_at ?? now(),
        ];
    }

    /**
     * Risolto, chiuso o riaperto; gli altri cambi di stato non compaiono.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private static function statusEvent(?Status $old, ?Status $new): array
    {
        if ($old === null || $new === null) {
            return [null, null];
        }

        $rank = fn (Status $s): int => match ($s->type) {
            StatusType::Open => 0,
            StatusType::Resolved => 1,
            StatusType::Closed => 2,
        };

        return match (true) {
            $rank($old) < 2 && $rank($new) === 2 => ['fa-power-off', 'closed'],
            $rank($old) < 1 && $rank($new) === 1 => ['fa-thumbs-o-up', 'resolved'],
            $rank($old) >= 1 && $rank($new) === 0 => ['fa-refresh', 'reopened'],
            default => [null, null],
        };
    }
}
