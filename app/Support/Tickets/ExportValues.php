<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Models\Ticket;
use App\Models\User;
use App\Support\CustomFields\CustomFields;
use App\Support\Fields;
use App\Support\Ui\TicketUi;

/**
 * Valore testuale di una colonna per CSV ed Excel (csv_format_* / excel_format_*).
 */
final class ExportValues
{
    public static function value(Ticket $ticket, string $column): string
    {
        $userName = fn ($u) => $u === null ? '' : ($u->name !== '' ? $u->name : $u->username);

        return match ($column) {
            'id' => $ticket->displayId(),
            'project_id' => $ticket->project->name,
            'reporter_id' => $userName($ticket->reporter),
            'handler_id' => $userName($ticket->handler),
            'priority' => $ticket->priorityLabel(),
            'severity' => $ticket->severityLabel(),
            'reproducibility' => (string) (Fields::labels('reproducibilities')[$ticket->reproducibility] ?? ''),
            'resolution' => (string) (Fields::labels('resolutions')[$ticket->resolution] ?? ''),
            'version' => (string) $ticket->version?->name,
            'fixed_in_version' => (string) $ticket->fixedInVersion?->name,
            'target_version' => (string) $ticket->targetVersion?->name,
            'category_id' => (string) $ticket->category?->name,
            'date_submitted' => TicketUi::date($ticket->created_at),
            'last_updated' => TicketUi::date($ticket->updated_at),
            'due_date' => $ticket->due_date ? TicketUi::date($ticket->due_date) : '',
            'view_state' => $ticket->is_private ? __('privato') : __('pubblico'),
            'summary' => $ticket->summary,
            'description' => $ticket->description,
            'steps_to_reproduce' => (string) $ticket->steps_to_reproduce,
            'additional_information' => (string) $ticket->additional_info,
            'status' => $ticket->status->label(),
            'tags' => $ticket->tags->pluck('name')->implode(', '),
            'bugnotes_count' => (string) ($ticket->getAttribute('visible_notes_count') ?? 0),
            'attachment_count' => (string) ($ticket->getAttribute('attachments_count') ?? 0),
            'votes' => (string) ($ticket->getAttribute('voters_count') ?? 0),
            default => str_starts_with($column, 'custom_') ? CustomFields::cell(auth()->user() instanceof User ? auth()->user() : null, $ticket, $column) : '',
        };
    }

    /**
     * csv_escape_string(): virgolette se servono e protezione dalle formule.
     */
    public static function csv(string $value): string
    {
        if ($value !== '' && str_contains('=-+@', $value[0])) {
            return '"'.str_replace('"', '""', "\t".$value).'"';
        }

        return strpbrk($value, "\",\r\n") !== false ? '"'.str_replace('"', '""', $value).'"' : $value;
    }
}
