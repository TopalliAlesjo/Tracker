<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use App\Support\Text\LineDiff;
use App\Support\Tickets\AttachmentStore;
use App\Support\Tickets\TicketService;
use App\Support\Tickets\TimeTracking;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * bugnote_add.php, bugnote_edit_page.php, bugnote_update.php,
 * bugnote_set_view_state.php e bugnote_delete.php.
 */
final class NoteController extends Controller
{
    public function __construct(private readonly TicketService $tickets, private readonly AttachmentStore $store) {}

    public function store(Request $request, int $ticket): RedirectResponse|JsonResponse
    {
        $user = $this->user($request);
        $issue = ProjectPermissions::visibleTickets($user)->whereKey($ticket)->with('project')->firstOrFail();
        $request->validate(['bugnote_text' => ['nullable', 'string', 'max:65535'], 'ufile' => ['nullable', 'array'], 'ufile.*' => ['file']]);

        $text = trim($request->string('bugnote_text')->toString());
        $files = array_values(array_filter((array) $request->file('ufile', [])));
        $minutes = TimeTracking::canTrack($user, $issue->project) ? TimeTracking::parse($request->string('time_tracking')->toString()) : 0;

        // Come il vecchio tracker: si può allegare un file senza scrivere la nota.
        if ($text === '' && $files === []) {
            throw ValidationException::withMessages(['bugnote_text' => __('Il campo obbligatorio «Nota» è vuoto.')]);
        }

        // Prima si controllano tutti i file: uno rifiutato non lascia gli altri su disco.
        foreach ($files as $file) {
            AttachmentStore::assertAcceptable($file);
        }

        $note = $this->tickets->batch(function () use ($user, $issue, $text, $files, $request, $minutes): ?TicketNote {
            $note = $text !== '' ? $this->tickets->addNote($user, $issue, $text, $request->boolean('private'), $this->pasted($request), minutes: $minutes) : null;

            if ($files !== []) {
                abort_unless(ProjectPermissions::can($user, $issue->project, 'attachments.upload'), 403);
                foreach ($files as $file) {
                    $this->tickets->attach($user, $issue, $file, $this->store, $note);
                }
            }

            return $note;
        });

        $request->session()->flash('note_draft_clear', true);
        $url = route('tickets.show', $issue).($note !== null ? '#c'.$note->id : '#bugnotes');

        // Invio con Dropzone (file trascinati): l'indirizzo torna in JSON.
        return $request->ajax() ? response()->json(['redirect' => $url]) : redirect()->to($url);
    }

    public function edit(Request $request, TicketNote $note): View
    {
        $user = $this->user($request);
        abort_unless(ProjectPermissions::canEditNote($user, $note), 404);
        abort_if(TicketService::isReadOnly($user, $note->ticket), 403, __('L\'anomalia è in sola lettura: va riaperta per modificarla.'));

        return view('notes.edit', ['title' => __('Aggiorna la nota'), 'note' => $note->load('ticket')]);
    }

    /**
     * bug_revision_view_page.php per le note: tutte le versioni, dalla più
     * recente, con le righe aggiunte e tolte rispetto alla precedente. Con
     * l'header X-Fragment restituisce solo il contenuto, per il popup.
     */
    public function revisions(Request $request, TicketNote $note): View
    {
        $user = $this->user($request);
        abort_unless(ProjectPermissions::canViewNoteRevisions($user, $note), 404);

        $revisions = $note->revisions()->with('user')->get()->all();
        $versions = [];
        foreach ($revisions as $i => $revision) {
            $versions[] = [
                'number' => $i + 1,
                'revision' => $revision,
                'diff' => $i > 0 ? LineDiff::compute($revisions[$i - 1]->body, $revision->body) : null,
            ];
        }
        $versions = collect(array_reverse($versions));

        return view($request->hasHeader('X-Fragment') ? 'notes.partials.revisions' : 'notes.revisions', [
            'title' => __('Versioni della nota ~:id', ['id' => Ticket::formatId($note->id)]),
            'note' => $note->load('ticket'),
            'versions' => $versions,
        ]);
    }

    public function update(Request $request, TicketNote $note): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['bugnote_text' => ['required', 'string', 'max:65535']], ['bugnote_text.required' => __('Il campo obbligatorio «Nota» è vuoto.')]);
        $this->tickets->updateNote($user, $note, $data['bugnote_text'], $note->is_private);

        return redirect()->to(route('tickets.show', $note->ticket_id).'#c'.$note->id);
    }

    public function toggleVisibility(Request $request, TicketNote $note): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless(ProjectPermissions::can($user, $note->ticket->project, 'tickets.set_private'), 403);
        $this->tickets->updateNote($user, $note, $note->body, $request->boolean('private'));

        return redirect()->to(route('tickets.show', $note->ticket_id).'#c'.$note->id);
    }

    /** Pagina di conferma «Eliminare questa nota?». */
    public function confirmDelete(Request $request, TicketNote $note): View
    {
        abort_unless(ProjectPermissions::canEditNote($this->user($request), $note), 404);
        abort_if(TicketService::isReadOnly($this->user($request), $note->ticket), 403, __('L\'anomalia è in sola lettura: va riaperta per modificarla.'));

        return view('partials.confirm', [
            'title' => __('Cancella'),
            'message' => __('Eliminare questa nota?'),
            'action' => route('notes.destroy', $note),
            'method' => 'DELETE',
            'button' => __('Cancella nota'),
        ]);
    }

    public function destroy(Request $request, TicketNote $note): RedirectResponse
    {
        $ticket = $note->ticket_id;
        $this->tickets->deleteNote($this->user($request), $note);

        return redirect()->to(route('tickets.show', $ticket).'#bugnotes');
    }

    /**
     * @return list<int>
     */
    private function pasted(Request $request): array
    {
        return array_values(array_filter(array_map('intval', (array) $request->input('attachments', [])), fn (int $id) => $id > 0));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
