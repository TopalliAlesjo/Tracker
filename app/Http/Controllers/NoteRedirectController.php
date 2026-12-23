<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\TicketNote;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * «~456» nel testo porta qui: si apre il ticket all'altezza della nota.
 */
final class NoteRedirectController extends Controller
{
    public function __invoke(Request $request, TicketNote $note): RedirectResponse
    {
        $user = $request->user();
        assert($user instanceof User);
        abort_unless(ProjectPermissions::canViewNote($user, $note), 404);

        return redirect()->to(route('tickets.show', $note->ticket_id).'#c'.$note->id);
    }
}
