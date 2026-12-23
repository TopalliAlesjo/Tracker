<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Indirizzi del vecchio tracker (view.php?id=12, my_view_page.php, …) reindirizzati
 * alle pagine corrispondenti: segnalibri e link nelle email continuano a funzionare.
 */
final class LegacyUrlController extends Controller
{
    public function __invoke(Request $request, string $page): RedirectResponse
    {
        $id = $request->integer('id') ?: $request->integer('bug_id');

        $target = match ($page) {
            'view', 'bug_view_page', 'bug_view_advanced_page' => $id > 0 ? route('tickets.show', $id) : null,
            'bug_update_page', 'bug_update_advanced_page' => $id > 0 ? route('tickets.edit', $id) : null,
            'bug_change_status_page' => $id > 0 ? route('tickets.status', ['ticket' => $id, 'new_status' => $request->query('new_status')]) : null,
            'index', 'main_page', 'my_view_page' => route('home'),
            'view_all_bug_page', 'view_all_set' => route('tickets.index'),
            'bug_report_page', 'bug_report_advanced_page' => route('tickets.create'),
            'recap_page' => route('recap'),
            'changelog_page' => route('changelog'),
            'roadmap_page' => route('roadmap'),
            'summary_page' => route('summary'),
            'account_page' => route('account'),
            'account_prefs_page' => route('account.prefs'),
            'account_manage_columns_page' => route('account.columns'),
            'api_tokens_page' => route('account.ai'),
            'manage_overview_page' => route('manage'),
            'manage_user_page' => route('admin.users'),
            'manage_proj_page' => route('admin.projects'),
            'manage_custom_field_page' => route('admin.custom-fields'),
            'login_page' => route('login'),
            default => null,
        };

        if ($target !== null && $page === 'view' && $request->filled('nbn')) {
            $target .= '#bugnotes';
        }

        abort_if($target === null, 404);

        return redirect()->to($target, 301);
    }
}
