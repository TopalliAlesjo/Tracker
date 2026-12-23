<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Support\FileDownload;
use App\Support\LocalTime;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\IssueFilter;
use App\Support\Tickets\TimeTracking;
use App\Support\Ui\CurrentProject;
use Generator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * billing_page.php: tempo impiegato per anomalia e per utente in un periodo,
 * nel progetto scelto (e sottoprogetti), con esportazione CSV.
 */
final class TimeReportController extends Controller
{
    /** Anomalie elencate al massimo nella pagina. */
    private const MAX_TICKETS = 1000;

    public function __invoke(Request $request): View|Response
    {
        $user = $request->user();
        assert($user instanceof User);
        abort_unless(TimeTracking::enabled() && CurrentProject::canAny($user, 'time.report'), 403);

        // Giorni interi nel fuso dell'utente, primo e ultimo compresi.
        $from = $this->day($request, 'from') ?? LocalTime::now()->startOfMonth();
        $to = ($this->day($request, 'to') ?? LocalTime::now())->endOfDay();
        $projectId = CurrentProject::id($user);

        // Solo i progetti in cui l'utente può fare il resoconto e le note che può leggere.
        $projects = ProjectPermissions::visibleProjectList($user)->filter(fn (Project $p): bool => ProjectPermissions::can($user, $p, 'time.report'))->pluck('id');
        if ($projectId !== null && $projectId > 0) {
            $projects = $projects->intersect([$projectId, ...IssueFilter::descendants((int) $projectId)]);
        }
        $readable = ProjectPermissions::readableNotes($user);
        $notes = fn (): Builder => TicketNote::query()
            ->whereIn('ticket_notes.ticket_id', ProjectPermissions::visibleTickets($user)->whereIn('tickets.project_id', $projects)->select('tickets.id'))
            ->where('ticket_notes.time_minutes', '>', 0)
            ->whereBetween('ticket_notes.created_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->when($readable !== null, $readable);

        if ($request->query('export') === 'csv') {
            return FileDownload::fromParts($this->csv($notes()), 'text/csv; charset=UTF-8', 'tempo-impiegato.csv');
        }

        // I totali li fa il database; nella tabella le prime anomalie, tutte nel CSV.
        $byUser = $notes()->toBase()->groupBy('ticket_notes.user_id')->selectRaw('ticket_notes.user_id, SUM(ticket_notes.time_minutes) as minutes, MIN(ticket_notes.created_at) as first_at')
            ->orderBy('first_at')->orderBy('ticket_notes.user_id')->get();
        $byTicket = $notes()->toBase()->groupBy('ticket_notes.ticket_id')->selectRaw('ticket_notes.ticket_id, MIN(ticket_notes.created_at) as first_at')
            ->orderBy('first_at')->orderBy('ticket_notes.ticket_id')->limit(self::MAX_TICKETS + 1)->pluck('ticket_id');
        $shown = $byTicket->take(self::MAX_TICKETS);
        $details = $notes()->toBase()->whereIn('ticket_notes.ticket_id', $shown)->groupBy('ticket_notes.ticket_id', 'ticket_notes.user_id')
            ->selectRaw('ticket_notes.ticket_id, ticket_notes.user_id, SUM(ticket_notes.time_minutes) as minutes, MIN(ticket_notes.created_at) as first_at')
            ->orderBy('first_at')->orderBy('ticket_notes.user_id')->get()->groupBy('ticket_id');

        return view('time.report', [
            'title' => __('Tempo impiegato'),
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'ticketIds' => $shown,
            'more' => $byTicket->count() > self::MAX_TICKETS,
            'tickets' => Ticket::query()->whereKey($shown)->get(['id', 'project_id', 'summary'])->keyBy('id'),
            'details' => $details,
            'byUser' => $byUser,
            'users' => User::query()->whereIn('id', $byUser->pluck('user_id'))->get()->keyBy('id'),
            'total' => (int) $byUser->sum('minutes'),
        ]);
    }

    /**
     * @param  Builder<TicketNote>  $notes
     * @return Generator<string>
     */
    private function csv(Builder $notes): Generator
    {
        yield "\u{FEFF}Anomalia,Riassunto,Utente,Data,Minuti,Tempo\r\n";
        $rows = $notes->select(['ticket_notes.id', 'ticket_notes.ticket_id', 'ticket_notes.user_id', 'ticket_notes.created_at', 'ticket_notes.time_minutes'])
            ->with(['user', 'ticket:id,project_id,summary'])->orderBy('ticket_notes.created_at')->orderBy('ticket_notes.id')->lazy(1000);
        foreach ($rows as $note) {
            yield implode(',', array_map(fn ($v): string => '"'.(preg_match('/^[=\-+@]/', (string) $v) === 1 ? "\t" : '').str_replace('"', '""', (string) $v).'"', [
                $note->ticket->displayId(), $note->ticket->summary, $note->user->username,
                LocalTime::format($note->created_at, 'Y-m-d H:i'), $note->time_minutes, TimeTracking::format($note->time_minutes),
            ]))."\r\n";
        }
    }

    private function day(Request $request, string $key): ?Carbon
    {
        $value = $request->query($key);

        return LocalTime::parse(is_string($value) ? $value : null)?->setTimezone(LocalTime::zone())->startOfDay();
    }
}
