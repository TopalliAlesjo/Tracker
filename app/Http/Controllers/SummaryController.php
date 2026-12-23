<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\StatusType;
use App\Models\Status;
use App\Models\User;
use App\Support\Tickets\IssueFilter;
use App\Support\Tickets\Summary;
use App\Support\Ui\CurrentProject;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** summary_page.php */
final class SummaryController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        assert($user instanceof User);
        abort_unless(CurrentProject::can($user, 'summary.view'), 403);

        // Dal pulsante «Sommario» dell'elenco: il filtro corrente; altrimenti tutte le anomalie del progetto.
        $filter = IssueFilter::normalize(['status' => [IssueFilter::ANY]]);
        if ($request->filled('filter')) {
            $decoded = json_decode((string) base64_decode(strtr((string) $request->input('filter'), '-_', '+/'), true), true);
            $filter = IssueFilter::normalize(is_array($decoded) ? $decoded : []);
        }

        $openIds = Status::query()->where('type', StatusType::Open->value)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return view('summary.index', [
            'title' => __('Sommario'),
            'summary' => new Summary($user, $filter),
            'openStatus' => $openIds === [] ? [-99] : $openIds,
        ]);
    }
}
