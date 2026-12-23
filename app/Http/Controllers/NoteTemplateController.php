<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\NoteTemplate;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Testi predefiniti per le note (note snippets, richiesta del vecchio tracker): i propri,
 * e quelli condivisi gestiti da chi ha manage.view.
 */
final class NoteTemplateController extends Controller
{
    public function index(Request $request): View
    {
        $user = $this->user($request);
        $projects = ProjectPermissions::visibleProjectList($user);

        return view('account.note-templates', [
            'title' => __('Testi predefiniti'),
            // Di quelli condivisi, solo i generali e quelli dei progetti che l'utente vede.
            'templates' => NoteTemplate::query()->with('project')
                ->where(fn ($q) => $q->where('user_id', $user->id)->orWhereNull('user_id'))
                ->where(fn ($q) => $q->whereNull('project_id')->orWhereIn('project_id', $projects->pluck('id')))
                ->orderBy('name')->get(),
            'projects' => $projects,
            'canShare' => $user->hasPermission('manage.view'),
            'user' => $user,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $projects = ProjectPermissions::visibleProjectList($user)->pluck('id')->all();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'body' => ['required', 'string', 'max:65535'],
            'project_id' => ['nullable', 'integer', Rule::in($projects)],
        ]);

        NoteTemplate::query()->create([
            'name' => trim($data['name']),
            'body' => str_replace(["\r\n", "\r"], "\n", $data['body']),
            'project_id' => $data['project_id'] ?? null,
            'user_id' => $request->boolean('shared') && $user->hasPermission('manage.view') ? null : $user->id,
        ]);

        return redirect()->route('account.note-templates')->with('status', __('Testo predefinito salvato.'));
    }

    public function destroy(Request $request, NoteTemplate $template): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($template->user_id === $user->id || ($template->user_id === null && $user->hasPermission('manage.view')), 403);
        $template->delete();

        return redirect()->route('account.note-templates')->with('status', __('Testo predefinito eliminato.'));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
