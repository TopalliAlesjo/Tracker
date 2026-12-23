<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\TicketNote;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\IssueFilter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;

/**
 * Ricerca globale: anomalie (riassunto, testi, note), note e allegati per nome,
 * solo tra quello che l'utente può vedere. Corrispondenze evidenziate.
 */
final class SearchController extends Controller
{
    private const LIMIT = 50;

    public function __invoke(Request $request): View
    {
        $user = $request->user();
        assert($user instanceof User);
        $q = mb_substr(trim(is_string($request->input('q')) ? $request->input('q') : ''), 0, 100);

        $tickets = collect();
        $notes = collect();
        $files = collect();
        if (mb_strlen($q) >= 2) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
            $visible = ProjectPermissions::visibleTickets($user)->select('tickets.id');

            $tickets = IssueFilter::query($user, IssueFilter::normalize(['project_id' => [IssueFilter::ANY], 'status' => [IssueFilter::ANY], 'search' => $q]))
                ->with(['status', 'project'])->reorder()->latest('tickets.updated_at')->limit(self::LIMIT)->get();

            $notes = TicketNote::query()->whereIn('ticket_id', $visible)->where('body', 'like', $like)
                ->with(['ticket.project', 'user'])->latest()->limit(self::LIMIT * 2)->get()
                ->filter(fn (TicketNote $n): bool => ProjectPermissions::canViewNote($user, $n))->take(self::LIMIT)->values();

            $files = Attachment::query()->whereIn('ticket_id', $visible)->where('filename', 'like', $like)
                ->with(['ticket', 'note'])->latest()->limit(self::LIMIT * 2)->get()
                ->filter(fn (Attachment $a): bool => $a->note === null || ProjectPermissions::canViewNote($user, $a->note))->take(self::LIMIT)->values();
        }

        return view('search.index', [
            'title' => __('Ricerca'),
            'q' => $q,
            'tickets' => $tickets,
            'notes' => $notes,
            'files' => $files,
        ]);
    }

    /** Testo escapato con le corrispondenze in <mark>; per le note, un estratto attorno alla prima. */
    public static function highlight(string $text, string $q, int $context = 0): HtmlString
    {
        if ($context > 0) {
            $pos = mb_stripos($text, $q);
            $start = max(0, ($pos === false ? 0 : $pos) - $context);
            $text = ($start > 0 ? '…' : '').mb_substr($text, $start, $context * 2 + mb_strlen($q)).(mb_strlen($text) > $start + $context * 2 + mb_strlen($q) ? '…' : '');
        }
        // Prima si trovano le corrispondenze, poi si scrive l'HTML: cercando «amp» non si toccano le entità come «&amp;».
        $parts = $q === '' ? false : preg_split('/('.preg_quote($q, '/').')/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return new HtmlString(e($text));
        }

        return new HtmlString(implode('', array_map(static fn (string $part, int $i): string => $i % 2 === 1 ? '<mark>'.e($part).'</mark>' : e($part), $parts, array_keys($parts))));
    }
}
