<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Mcp\Tools\UpdateTicket;
use App\Models\Attachment;
use App\Models\CustomField;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\TicketRelation;
use App\Models\User;
use App\Support\CustomFields\CustomFields;
use App\Support\Fields;
use App\Support\LocalTime;
use App\Support\Projects\ProjectPermissions;
use App\Support\Statuses\Workflow;
use App\Support\Tickets\TicketService;
use App\Support\Tickets\TimeTracking;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Forma dei ticket nelle risposte MCP, uguale in tutti gli strumenti: nomi
 * italiani (stato per chiave ed etichetta, priorità per nome), utenti per nome
 * utente (mai l'email), date ISO nel fuso di Tracker, link alla pagina e
 * cosa l'utente può fare dopo, così l'AI non deve indovinare.
 */
final class TicketPresenter
{
    /**
     * Riga compatta per gli elenchi.
     *
     * @return array<string, mixed>
     */
    public static function row(Ticket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'summary' => $ticket->summary,
            'project' => $ticket->project->name,
            'category' => $ticket->category?->name,
            'status' => self::status($ticket->status),
            'priority' => Fields::priorityLabel($ticket->priority),
            'severity' => Fields::severityLabel($ticket->severity),
            'assigned_to' => self::person($ticket->handler),
            'reporter' => self::person($ticket->reporter),
            'private' => $ticket->is_private,
            'due_date' => self::date($ticket->due_date),
            'created_at' => self::date($ticket->created_at),
            'updated_at' => self::date($ticket->updated_at),
            'url' => route('tickets.show', $ticket),
        ];
    }

    /**
     * Ticket completo: campi, note visibili (dalla più vecchia), allegati, relazioni,
     * etichette, chi lo segue e cosa l'utente può fare ora.
     *
     * @return array<string, mixed>
     */
    public static function full(User $user, Ticket $ticket): array
    {
        $ticket->loadMissing(['project', 'category', 'reporter', 'handler', 'status', 'version', 'targetVersion', 'fixedInVersion', 'attachments.user', 'tags']);
        $notes = ProjectPermissions::visibleNotes($user, $ticket)->with(['user', 'attachments'])->withCount('revisions')->get();
        $noteIds = $notes->pluck('id')->all();
        $values = CustomFields::values($ticket);
        $tracking = TimeTracking::enabled();

        return [
            'id' => $ticket->id,
            'summary' => $ticket->summary,
            'description' => $ticket->description,
            'steps_to_reproduce' => (string) $ticket->steps_to_reproduce,
            'additional_info' => (string) $ticket->additional_info,
            'project' => ['id' => $ticket->project->id, 'name' => $ticket->project->name, 'code' => $ticket->project->code],
            'category' => $ticket->category?->name,
            'status' => self::status($ticket->status),
            'resolution' => config('tracker.fields.resolutions')[$ticket->resolution] ?? null,
            'priority' => Fields::priorityLabel($ticket->priority),
            'severity' => Fields::severityLabel($ticket->severity),
            'reproducibility' => config('tracker.fields.reproducibilities')[$ticket->reproducibility] ?? null,
            'private' => $ticket->is_private,
            'sticky' => $ticket->is_sticky,
            'assigned_to' => self::person($ticket->handler),
            'reporter' => self::person($ticket->reporter),
            'version' => $ticket->version?->name,
            'target_version' => $ticket->targetVersion?->name,
            'fixed_in_version' => $ticket->fixedInVersion?->name,
            'due_date' => self::date($ticket->due_date),
            'created_at' => self::date($ticket->created_at),
            'updated_at' => self::date($ticket->updated_at),
            'tags' => $ticket->tags->pluck('name')->values()->all(),
            'custom_fields' => CustomFields::readable($user, $ticket->project)
                ->mapWithKeys(fn (CustomField $field): array => [$field->name => (string) ($values[$field->id] ?? '')])->all(),
            'attachments' => $ticket->attachments
                ->filter(fn (Attachment $a): bool => $a->note_id === null || in_array($a->note_id, $noteIds, true))
                ->map(fn (Attachment $a): array => [
                    'id' => $a->id, 'filename' => $a->filename, 'size' => $a->size, 'content_type' => $a->mime,
                    'readable' => in_array($a->previewKind(), ['code', 'image'], true), 'note_id' => $a->note_id,
                    'uploaded_by' => $a->user?->username, 'created_at' => self::date($a->created_at),
                ])->values()->all(),
            'notes' => $notes->map(fn (TicketNote $note): array => [
                'id' => $note->id,
                'author' => $note->user->username,
                'author_name' => $note->user->name,
                'text' => $note->body,
                'private' => $note->is_private,
                'type' => $note->note_type,
                'time_minutes' => $note->time_minutes,
                'versions' => max(1, (int) $note->getAttribute('revisions_count')),
                'created_at' => self::date($note->created_at),
                'updated_at' => self::date($note->updated_at),
            ])->values()->all(),
            'relationships' => self::relationships($user, $ticket),
            'watching' => $ticket->watchers()->where('users.id', $user->id)->exists(),
            'watchers' => $ticket->watchers()->count(),
            'time_total_minutes' => $tracking ? (int) $notes->sum('time_minutes') : null,
            'url' => route('tickets.show', $ticket),
            'you_can' => self::allowed($user, $ticket),
        ];
    }

    /**
     * Cosa l'utente può fare sul ticket, con il percorso più breve verso uno
     * stato «risolto» che il workflow gli consente.
     *
     * @return array<string, mixed>
     */
    public static function allowed(User $user, Ticket $ticket): array
    {
        $project = $ticket->project;
        $readOnly = TicketService::isReadOnly($user, $ticket);
        $role = ProjectPermissions::roleIn($user, $project);
        $workflow = app(Workflow::class);
        $next = $workflow->targetsFor($user, $ticket->status, $role);

        return [
            'update' => ! $readOnly && ProjectPermissions::can($user, $project, 'tickets.update'),
            'assign' => ! $readOnly && ProjectPermissions::can($user, $project, 'tickets.assign'),
            'add_note' => ! $readOnly && ProjectPermissions::can($user, $project, 'notes.add'),
            'private_notes' => ProjectPermissions::canViewPrivateNotes($user, $project),
            'track_time' => TimeTracking::canTrack($user, $project),
            // Parametri di update-ticket che l'utente può usare su questo ticket.
            'editable_fields' => $readOnly ? [] : array_keys(array_filter(UpdateTicket::FIELDS,
                fn (string $column): bool => ProjectPermissions::can($user, $project, (string) TicketService::fieldPermission($column)))),
            'change_status_to' => $next->map(fn (Status $s): array => self::status($s))->values()->all(),
            'path_to_resolved' => self::pathToResolved($workflow, $user, $ticket->status, $role),
            'read_only' => $readOnly,
        ];
    }

    /**
     * @return array{key: string, label: string, type: string}
     */
    public static function status(Status $status): array
    {
        return ['key' => $status->key, 'label' => $status->label(), 'type' => $status->type->value];
    }

    public static function date(?Carbon $date): ?string
    {
        return $date === null ? null : $date->copy()->setTimezone(LocalTime::zone())->toIso8601String();
    }

    /**
     * @return array{username: string, name: string}|null
     */
    public static function person(?User $user): ?array
    {
        return $user === null ? null : ['username' => $user->username, 'name' => $user->name];
    }

    /**
     * Chiavi degli stati da attraversare per arrivare a uno stato di tipo
     * «resolved» (ricerca in ampiezza sul workflow dell'utente), null se non
     * può arrivarci da solo; [] se è già risolto o chiuso.
     *
     * @return list<string>|null
     */
    private static function pathToResolved(Workflow $workflow, User $user, Status $from, string $role): ?array
    {
        if ($from->type->value !== 'open') {
            return [];
        }
        $queue = [[$from, []]];
        $seen = [$from->id => true];
        while ($queue !== []) {
            [$status, $path] = array_shift($queue);
            foreach ($workflow->targetsFor($user, $status, $role) as $target) {
                if (isset($seen[$target->id])) {
                    continue;
                }
                $seen[$target->id] = true;
                $steps = [...$path, $target->key];
                // «Sospesa» è di tipo resolved ma non è una soluzione: si attraversa, non è una meta.
                if ($target->type->value === 'resolved' && $target->key !== 'suspended') {
                    return $steps;
                }
                if (count($steps) < 8) {
                    $queue[] = [$target, $steps];
                }
            }
        }

        return null;
    }

    /**
     * @return array<int, array{type: string, ticket: int, summary: string, status: string}>
     */
    private static function relationships(User $user, Ticket $ticket): array
    {
        /** @var Collection<int, TicketRelation> $relations */
        $relations = TicketRelation::query()->with(['source.status', 'target.status', 'source.project', 'target.project'])
            ->where('source_id', $ticket->id)->orWhere('target_id', $ticket->id)->get();

        return $relations->map(function (TicketRelation $r) use ($ticket, $user): ?array {
            $outgoing = $r->source_id === $ticket->id;
            $other = $outgoing ? $r->target : $r->source;
            if (! ProjectPermissions::canViewTicket($user, $other)) {
                return null;
            }
            $type = match ($r->type) {
                'duplicate_of' => $outgoing ? 'duplicate_of' : 'has_duplicate',
                'parent_of' => $outgoing ? 'parent_of' : 'child_of',
                default => 'related',
            };

            return ['type' => $type, 'ticket' => $other->id, 'summary' => $other->summary, 'status' => $other->status->key];
        })->filter()->values()->all();
    }
}
