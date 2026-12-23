<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Import\LegacyImport;
use App\Support\System\HealthChecks;
use Illuminate\Contracts\View\View;

/**
 * Gestisci → Stato del sistema: quello che serve per capire se Tracker
 * funziona (database, coda, scheduler, email, spazio degli allegati).
 */
final class SystemStatusController extends Controller
{
    public const HEARTBEAT = 'tracker:scheduler_heartbeat';

    public function __invoke(): View
    {
        $groups = HealthChecks::groups();

        return view('manage.system', [
            'title' => __('Stato del sistema'),
            'groups' => $groups,
            'import' => LegacyImport::state(),
            'problems' => array_values(array_filter(array_merge(...array_values($groups)), fn (array $check): bool => $check['state'] !== 'ok')),
        ]);
    }
}
