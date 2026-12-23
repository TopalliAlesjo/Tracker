<?php

declare(strict_types=1);

namespace App\Support\Ui;

use App\Enums\StatusType;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Fields;
use App\Support\Locales;
use App\Support\LocalTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/**
 * Piccoli pezzi di presentazione ripetuti in più pagine, scritti come le
 * funzioni print_* e icon_* del vecchio tracker.
 */
final class TicketUi
{
    /** $g_status_icon_arr: icona per priorità. */
    private const PRIORITY_ICONS = [
        20 => 'fa-chevron-down fa-lg green',
        30 => 'fa-minus fa-lg orange2',
        40 => 'fa-chevron-up fa-lg red',
        50 => 'fa-arrow-up fa-lg red',
        60 => 'fa-exclamation-triangle fa-lg red',
    ];

    public static function priorityIcon(int $priority): HtmlString
    {
        $icon = self::PRIORITY_ICONS[$priority] ?? null;

        return new HtmlString($icon === null
            ? '&#160;'
            : '<i class="fa '.$icon.' " title="'.e(Fields::priorityLabel($priority)).'"></i>');
    }

    /**
     * Gravità in grassetto da «maggiore» in su, se l'anomalia non è chiusa
     * (print_formatted_severity_string).
     */
    public static function severity(Ticket $ticket): HtmlString
    {
        $label = e(Fields::severityLabel($ticket->severity));
        $significant = $ticket->severity >= (int) config('tracker.fields.significant_severity', 60)
            && $ticket->status->type !== StatusType::Closed;

        return new HtmlString($significant ? '<span class="bold">'.$label.'</span>' : $label);
    }

    public static function priority(Ticket $ticket): HtmlString
    {
        $label = e(Fields::priorityLabel($ticket->priority));
        $significant = $ticket->priority >= (int) config('tracker.fields.high_priority', 40)
            && $ticket->status->type !== StatusType::Closed;

        return new HtmlString($significant ? '<span class="bold">'.$label.'</span>' : $label);
    }

    /**
     * Nome dell'utente come lo mostra il vecchio tracker con show_realname: nome reale con
     * il nome utente nel title, o il nome utente se il nome reale manca.
     */
    public static function userLink(?User $user): HtmlString
    {
        if ($user === null) {
            return new HtmlString('');
        }

        $url = e(route('users.show', $user));
        $real = trim($user->name);

        return new HtmlString($real !== '' && $real !== $user->username
            ? '<a title="'.e($user->username).'" href="'.$url.'">'.e($real).'</a>'
            : '<a href="'.$url.'">'.e($user->username).'</a>');
    }

    /**
     * Etichetta nelle tendine utenti: «Nome reale (nome utente)».
     */
    public static function userOption(User $user): string
    {
        $real = trim($user->name);
        $label = $real !== '' && $real !== $user->username ? $real.' ('.$user->username.')' : $user->username;

        return $user->isAbsent() ? __(':name — assente fino al :date', ['name' => $label, 'date' => Locales::date($user->absent_until, 'd/m')]) : $label;
    }

    public static function statusBox(Status $status): HtmlString
    {
        return new HtmlString('<i class="fa fa-square fa-status-box status-'.$status->id.'-fg" title="'.e($status->label()).'"></i>');
    }

    /**
     * Stato come etichetta piena nel colore configurato: si legge a colpo
     * d'occhio, a differenza del quadratino del vecchio tracker.
     */
    public static function statusPill(Status $status): HtmlString
    {
        return new HtmlString('<span class="state-pill" style="background:'.e($status->color).';color:'.e($status->textColor()).'">'.e($status->label()).'</span>');
    }

    /**
     * Gravità come etichetta: evidenziata da «maggiore» in su se l'anomalia
     * non è chiusa, discreta altrimenti.
     */
    public static function severityPill(Ticket $ticket): HtmlString
    {
        $significant = $ticket->severity >= (int) config('tracker.fields.significant_severity', 60)
            && $ticket->status->type !== StatusType::Closed;

        return new HtmlString('<span class="severity-pill'.($significant ? ' is-significant' : '').'">'.e(Fields::severityLabel($ticket->severity)).'</span>');
    }

    /**
     * Persona nelle griglie: iniziali in un cerchio e nome, oppure «non
     * assegnata» attenuato quando manca.
     */
    public static function personChip(?User $user, ?string $empty = null): HtmlString
    {
        if ($user === null) {
            return new HtmlString('<span class="person-chip is-empty"><span class="person-avatar" aria-hidden="true">—</span><span class="person-name">'.e($empty ?? __('non assegnata')).'</span></span>');
        }
        $name = trim($user->name) !== '' ? trim($user->name) : $user->username;
        $parts = preg_split('/\s+/u', $name) ?: [$name];
        $initials = mb_strtoupper(implode('', array_map(fn (string $p): string => mb_substr($p, 0, 1), array_slice($parts, 0, 2))));

        return new HtmlString('<a class="person-chip" href="'.e(route('users.show', $user)).'" title="'.e($user->username).'"><span class="person-avatar" aria-hidden="true">'.e($initials).'</span><span class="person-name">'.e($name).'</span></a>');
    }

    /** Icona della priorità seguita dal nome, per le schede di dettaglio. */
    public static function priorityWithLabel(Ticket $ticket): HtmlString
    {
        $icon = self::PRIORITY_ICONS[$ticket->priority] ?? null;

        return new HtmlString(($icon === null ? '' : '<i class="fa '.$icon.'" aria-hidden="true"></i> ').self::priority($ticket)->toHtml());
    }

    /** normal_date_format del vecchio tracker. */
    public static function dateTime(?Carbon $date): string
    {
        return (string) LocalTime::format($date, 'Y-m-d H:i');
    }

    /** short_date_format del vecchio tracker. */
    public static function date(?Carbon $date): string
    {
        return (string) LocalTime::format($date, 'Y-m-d');
    }

    /**
     * Livello di avviso della data di scadenza ($g_due_date_warning_levels):
     * overdue, high (entro 1 giorno), medium (entro 3), low (entro 7) o null.
     */
    public static function dueLevel(Ticket $ticket, ?Carbon $now = null): ?string
    {
        if ($ticket->due_date === null || $ticket->status->type !== StatusType::Open) {
            return null;
        }

        $seconds = $ticket->due_date->getTimestamp() - ($now ?? now())->getTimestamp();
        /** @var array<string, int> $levels */
        $levels = config('tracker.fields.due_date_warning_levels', []);

        foreach ($levels as $level => $limit) {
            // Come bug_overdue_level(): adesso > scadenza - anticipo.
            if ($seconds < $limit) {
                return $level;
            }
        }

        return null;
    }
}
