<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use App\Support\Rss;
use App\Support\Tickets\IssueFilter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * issues_rss.php: le ultime anomalie modificate che l'utente vede, in RSS 2.0.
 * Si accede con nome utente e chiave RSS (Account → Feed RSS), senza sessione.
 */
final class RssController extends Controller
{
    private const ITEMS = 50;

    public function issues(Request $request): Response
    {
        $user = User::query()->where('username', $request->string('username')->toString())->first();
        abort_unless($user instanceof User && Rss::matches($user, $request->string('key')->toString()), 404);
        app()->setLocale($user->preferredLocale());

        $project = null;
        if ($request->integer('project_id') > 0) {
            $project = ProjectPermissions::visibleProjectList($user)->firstWhere('id', $request->integer('project_id'));
            abort_unless($project instanceof Project, 404);
        }

        $filter = IssueFilter::normalize([
            'project_id' => $project !== null ? [$project->id] : [IssueFilter::ANY],
            'status' => [IssueFilter::ANY],
        ]);
        $tickets = IssueFilter::query($user, $filter)
            ->with(['project', 'category', 'reporter', 'status'])
            ->reorder()->orderByDesc('tickets.updated_at')->orderByDesc('tickets.id')
            ->limit(self::ITEMS)->get();

        $xml = view('rss.issues', [
            'title' => config('app.name').' - '.($project->name ?? __('Tutti i progetti')),
            'link' => $project !== null ? route('tickets.index') : url('/'),
            'tickets' => $tickets,
        ])->render();

        // I caratteri di controllo incollati nei testi non sono ammessi in XML: renderebbero illeggibile tutto il feed.
        return response((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $xml), 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8']);
    }
}
