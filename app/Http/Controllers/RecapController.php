<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Fields;
use App\Support\Tickets\Recap;
use App\Support\Ui\CurrentProject;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** recap_page.php */
final class RecapController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        assert($user instanceof User);

        $projectIds = Recap::projectIds($user, CurrentProject::get($user));
        abort_if($projectIds === [] && ! CurrentProject::canAny($user, 'recap.view'), 403);

        $statuses = Recap::statuses();
        $status = $request->integer('status');
        $status = $statuses->contains('id', $status) ? $status : 0;
        $days = max(0, min(36500, $request->integer('days')));
        $priority = $request->integer('priority');
        $priority = array_key_exists($priority, Fields::priorities()) ? $priority : 0;

        return view('recap.index', [
            'title' => __('Recap ticket'),
            'report' => Recap::report($user, $projectIds, $status, $days, $priority, $request->integer('page', 1)),
            'statuses' => $statuses,
            'status' => $status,
            'days' => $days,
            'priority' => $priority,
            'params' => array_filter(['status' => $status, 'days' => $days, 'priority' => $priority]),
        ]);
    }
}
