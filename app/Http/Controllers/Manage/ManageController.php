<?php

declare(strict_types=1);

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Mcp\McpSettings;
use App\Support\Statuses\StatusSetRepository;
use App\Support\System\ManageOverview;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** manage_overview_page.php: la porta d'ingresso di Gestisci. */
final class ManageController extends Controller
{
    public function overview(Request $request, StatusSetRepository $statuses): View
    {
        $user = $request->user();
        assert($user instanceof User);
        $overview = new ManageOverview($user, $statuses);

        return view('manage.overview', [
            'title' => __('Gestisci'),
            'todo' => $overview->todo(),
            'numbers' => $overview->numbers(),
            'sections' => $overview->sections(),
            'guide' => $overview->guide(),
            'info' => [
                'Versione Laravel' => app()->version(),
                'Versione PHP' => PHP_VERSION,
                'Driver del database' => DB::connection()->getDriverName(),
                'Fuso orario' => (string) config('tracker.general.timezone'),
                'Notifiche email' => config('tracker.notifications.enabled') ? __('attive') : __('disattivate'),
                'Accesso AI (MCP)' => McpSettings::enabled() ? __('attivo') : __('disattivato'),
            ],
        ]);
    }
}
