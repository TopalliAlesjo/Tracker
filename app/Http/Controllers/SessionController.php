<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Locales;
use App\Support\Ui\CurrentProject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class SessionController extends Controller
{
    /**
     * session_keepalive.php: rinnova la sessione mentre si scrive una nota.
     */
    public function keepalive(Request $request): Response
    {
        $request->session()->put('keepalive_last_ping', time());

        return response()->noContent()->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    /** Lingua scelta prima di entrare: resta in un cookie per un anno. */
    public function setLanguage(string $locale): RedirectResponse
    {
        abort_if(Locales::valid($locale) === null, 404);

        return back()->withCookie(cookie(Locales::COOKIE, $locale, 60 * 24 * 365));
    }

    /**
     * set_project.php: cambia il progetto corrente e torna alla pagina di prima
     * (alla lista se si era nel dettaglio di un'anomalia di un altro progetto).
     */
    public function setProject(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $projectId = $request->integer('project_id');
        CurrentProject::set($user, $projectId > 0 ? $projectId : null);

        $back = url()->previous();
        $sameHost = parse_url($back, PHP_URL_HOST) === $request->getHost();
        $isTicketPage = preg_match('#/tickets/\d+#', (string) parse_url($back, PHP_URL_PATH)) === 1;

        return $sameHost && ! $isTicketPage && ! str_contains($back, '/set-project')
            ? redirect()->to($back)
            : redirect()->route('tickets.index');
    }
}
