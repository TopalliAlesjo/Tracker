<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\StatusType;
use App\Models\Status;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\IssueFilter;
use App\Support\Tickets\Timeline;
use App\Support\Ui\CurrentProject;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * my_view_page.php: riquadri con le anomalie dell'utente e timeline.
 */
final class MyViewController extends Controller
{
    /** Riquadri disponibili e titolo da mostrare nelle preferenze ($g_my_view_boxes). */
    public const BOXES = [
        'assigned' => 'Assegnate a me (non risolte)',
        'collaborating' => 'Collaboro (non risolte)',
        'unassigned' => 'Non assegnate',
        'reported' => 'Segnalate da me',
        'resolved' => 'Risolte',
        'recent_mod' => 'Modificate recentemente',
        'monitored' => 'Sotto controllo da parte mia',
        'stale' => 'Ferme da troppo tempo',
    ];

    /** $g_my_view_bug_count */
    private const ROWS = 10;

    public function __invoke(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $days = max(0, $request->integer('days'));
        $all = $request->boolean('all');

        $notClosed = $this->statusIds(fn (Status $s) => $s->type !== StatusType::Closed);
        $notResolved = $this->statusIds(fn (Status $s) => $s->type === StatusType::Open);
        $resolved = $this->statusIds(fn (Status $s) => $s->type === StatusType::Resolved);

        // Riquadri e condizioni di my_view_inc.php, nell'ordine di $g_my_view_boxes.
        $boxes = [
            'assigned' => [__('Assegnate a me (non risolte)'), 'tickets.assign', ['handler_id' => [IssueFilter::MYSELF], 'status' => $notResolved]],
            'unassigned' => [__('Non assegnate'), null, ['handler_id' => [IssueFilter::NONE], 'status' => $notClosed]],
            'collaborating' => [__('Collaboro (non risolte)'), 'tickets.assign', ['collaborator_id' => [IssueFilter::MYSELF], 'status' => $notResolved]],
            'reported' => [__('Segnalate da me'), 'tickets.report', ['reporter_id' => [IssueFilter::MYSELF], 'status' => $notClosed]],
            'resolved' => [__('Risolte'), null, ['status' => $resolved]],
            'recent_mod' => [__('Modificate recentemente (30 Giorni)'), null, [
                'status' => [IssueFilter::ANY],
                'filter_by_last_updated_date' => true,
                'last_updated_start_date' => LocalTime::now()->subDays(30)->toDateString(),
                'last_updated_end_date' => LocalTime::now()->toDateString(),
            ]],
            'monitored' => [__('Sotto controllo da parte mia'), 'tickets.monitor', ['monitor_user_id' => [IssueFilter::MYSELF], 'status' => $notClosed]],
        ];
        // Anomalie aperte senza modifiche da stale_days giorni (Solo Tracker).
        $staleDays = (int) config('tracker.fields.stale_days', 14);
        if ($staleDays > 0) {
            $boxes['stale'] = [trans_choice('Ferme da più di :count giorno|Ferme da più di :count giorni', $staleDays), null, [
                'status' => $notResolved,
                'filter_by_last_updated_date' => true,
                'last_updated_start_date' => '2000-01-01',
                'last_updated_end_date' => LocalTime::now()->subDays($staleDays)->toDateString(),
            ]];
        }

        // Riquadri scelti dall'utente, nel suo ordine (Preferenze → La mia vista).
        $chosen = $user->preferences['my_view_boxes'] ?? null;
        if (is_array($chosen)) {
            $ordered = [];
            foreach ($chosen as $key) {
                if (is_string($key) && isset($boxes[$key])) {
                    $ordered[$key] = $boxes[$key];
                }
            }
            $boxes = $ordered;
        }

        $data = [];
        foreach ($boxes as $key => [$title, $permission, $criteria]) {
            if ($permission !== null && ! CurrentProject::canAny($user, $permission)) {
                continue;
            }

            $filter = IssueFilter::normalize($criteria);
            $query = IssueFilter::query($user, $filter);
            $total = (clone $query)->count();

            $data[$key] = [
                'title' => $title,
                'link' => route('tickets.index', IssueFilter::link($criteria)),
                'total' => $total,
                'tickets' => $total === 0 ? collect() : $query->with(['status', 'project', 'category'])->withCount(['attachments' => ProjectPermissions::readableAttachments($user)])->limit(self::ROWS)->get(),
            ];
        }

        $end = now()->subDays($days);
        $start = $end->copy()->subDays(7);
        $events = Timeline::events($user, $start, $end, $all ? null : Timeline::MAX_EVENTS + 1);

        return view('my-view.index', [
            'title' => __('Riepilogo personale'),
            'boxes' => $data,
            'currentProjectId' => CurrentProject::id($user),
            'highlightSince' => now()->subHours(6),
            'events' => array_slice($events, 0, $all ? null : Timeline::MAX_EVENTS),
            'moreEvents' => ! $all && count($events) > Timeline::MAX_EVENTS,
            'days' => $days,
            'autoRefresh' => AccountController::prefs($user)['refresh_delay'],
            'start' => $start,
            'end' => $end,
        ]);
    }

    /**
     * @param  callable(Status): bool  $keep
     * @return list<int>
     */
    private function statusIds(callable $keep): array
    {
        $ids = Status::query()->where('is_active', true)->orderBy('position')->get()->filter($keep)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        return $ids === [] ? [-99] : array_values($ids);
    }
}
