<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\User;
use App\Support\FileDownload;
use App\Support\Locales;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\Columns;
use App\Support\Tickets\ExportValues;
use App\Support\Tickets\IssueFilter;
use App\Support\Tickets\IssueList;
use App\Support\Ui\CurrentProject;
use Generator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * csv_export.php, excel_xml_export.php e print_all_bug_page.php: le anomalie
 * del filtro corrente (o di quello nell'indirizzo), tutte, senza paginazione.
 */
final class TicketExportController extends Controller
{
    public function csv(Request $request): Response|RedirectResponse
    {
        $user = $this->user($request);
        $ids = IssueList::ids($user, $this->filter($request, $user));
        if ($ids === []) {
            return redirect()->route('tickets.filter', ['type' => 0]);
        }

        $columns = Columns::for($user, 'csv');
        $titles = array_map(fn (string $c) => Columns::all()[$c][0], $columns);
        // Excel scambia per SYLK un file che inizia con «ID,».
        if (($titles[0] ?? '') === 'ID') {
            $titles[0] = 'Id';
        }

        $lines = (function () use ($user, $ids, $columns, $titles): Generator {
            yield "\u{FEFF}".implode(',', array_map([ExportValues::class, 'csv'], $titles))."\r\n";
            foreach (IssueList::each($user, $ids) as $ticket) {
                yield implode(',', array_map(fn (string $c) => ExportValues::csv(ExportValues::value($ticket, $c)), $columns))."\r\n";
            }
        })();

        return FileDownload::fromParts($lines, 'text/csv; charset=UTF-8', $this->filename($user).'.csv');
    }

    public function excel(Request $request): Response|RedirectResponse
    {
        $user = $this->user($request);
        $ids = IssueList::ids($user, $this->filter($request, $user));
        if ($ids === []) {
            return redirect()->route('tickets.filter', ['type' => 0]);
        }

        $columns = Columns::for($user, 'excel');
        $cell = fn (string $value, string $type = 'String') => '<Cell ><Data ss:Type="'.$type.'">'.htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8').'</Data></Cell>';

        $head = '<?xml version="1.0" encoding="UTF-8"?><?mso-application progid="Excel.Sheet"?>'."\n"
            .' <Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'."\n"
            .' xmlns:x="urn:schemas-microsoft-com:office:excel"'."\n"
            .' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"'."\n"
            .' xmlns:html="http://www.w3.org/TR/REC-html40">'."\n"
            .' <Worksheet ss:Name="'.rawurlencode($this->filename($user)).'">'."\n<Table>\n"
            .'<Column ss:Index="1" ss:AutoFitWidth="0" ss:Width="110"/>'."\n"
            .'<Row>'.implode("\n", array_map(fn (string $c) => $cell(Columns::all()[$c][0]), $columns))."\n</Row>";

        $parts = (function () use ($user, $ids, $columns, $cell, $head): Generator {
            yield $head;
            foreach (IssueList::each($user, $ids) as $ticket) {
                yield '<Row>'.implode("\n", array_map(fn (string $c) => $cell(ExportValues::value($ticket, $c), $c === 'id' ? 'Number' : 'String'), $columns))."\n</Row>";
            }
            yield "\n</Table>\n</Worksheet></Workbook>\n";
        })();

        return FileDownload::fromParts($parts, 'application/vnd.ms-excel; charset=UTF-8', $this->filename($user).'.xml');
    }

    /**
     * Anomalie da stampare: tutte quelle del filtro o solo quelle scelte. È una pagina
     * sola, quindi oltre il limite si chiede di restringere il filtro.
     *
     * @param  array<string, mixed>  $filter
     * @param  list<int>  $selected
     * @return list<int>
     */
    private function printable(User $user, array $filter, array $selected): array
    {
        $ids = IssueList::ids($user, $filter);
        if ($selected !== []) {
            $ids = array_values(array_intersect($ids, $selected));
        }
        $max = max(1, (int) config('tracker.fields.print_max', 2000));
        if (count($ids) > $max) {
            throw ValidationException::withMessages(['print' => sprintf(__('Troppe anomalie da stampare: %s, al massimo %s. Restringi il filtro, oppure usa l\'esportazione CSV o Excel che non ha limiti.'),
                Locales::number(count($ids)), Locales::number($max))])->redirectTo(route('tickets.index'));
        }

        return $ids;
    }

    public function print(Request $request): View
    {
        $user = $this->user($request);
        abort_unless(CurrentProject::can($user, 'tickets.print'), 403);
        $filter = $this->filter($request, $user);
        // «Mostra solo quelle selezionate».
        $selected = $request->boolean('show_flag') ? array_values(array_map('intval', array_filter((array) $request->input('bug_arr', []), is_scalar(...)))) : [];
        $ids = $this->printable($user, $filter, $selected);

        return view('tickets.print', [
            'title' => config('app.name'),
            'heading' => config('app.name').' - '.(CurrentProject::get($user)->name ?? __('Tutti i progetti')),
            'tickets' => IssueList::each($user, $ids),
            'total' => count($ids),
            'columns' => Columns::for($user, 'print'),
            'filter' => $filter,
            'temporary' => $request->filled('filter') ? (string) $request->input('filter') : null,
            // Le esportazioni Word riprendono le anomalie scelte con «Mostra solo quelle selezionate».
            'selected' => $selected,
        ]);
    }

    /**
     * print_all_bug_page_word.php: una scheda completa per anomalia, come
     * documento Word (type_page=word) o pagina da leggere (type_page=html).
     */
    public function word(Request $request): Response
    {
        $user = $this->user($request);
        abort_unless(CurrentProject::can($user, 'tickets.print'), 403);
        $selected = array_values(array_filter(array_map('intval', explode(',', (string) $request->query('export', ''))), fn (int $id): bool => $id > 0));
        $ids = $this->printable($user, $this->filter($request, $user), $request->boolean('show_flag') ? $selected : []);

        $html = view('tickets.word', [
            'title' => config('app.name'),
            'viewer' => $user,
            'tickets' => IssueList::each($user, $ids, ['attachments']),
            'notes' => fn (Ticket $ticket) => ProjectPermissions::visibleNotes($user, $ticket)->with('user')->get(),
        ])->render();

        if ($request->query('type_page') !== 'word') {
            return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        }

        return response("\u{FEFF}".$html, 200, [
            'Content-Type' => 'application/msword; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$this->filename($user).'.doc"',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function filter(Request $request, User $user): array
    {
        if ($request->filled('filter')) {
            $decoded = json_decode((string) base64_decode(strtr((string) $request->input('filter'), '-_', '+/'), true), true);

            return IssueFilter::normalize(is_array($decoded) ? $decoded : []);
        }

        return IssueFilter::current($user);
    }

    private function filename(User $user): string
    {
        $name = CurrentProject::get($user)->name ?? ($user->name !== '' ? $user->name : $user->username);

        return (string) preg_replace('/[^\w\- ]+/u', '_', $name);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
