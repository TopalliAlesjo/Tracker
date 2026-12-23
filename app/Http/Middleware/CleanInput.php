<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Indirizzi e moduli malformati (collegamenti rovinati, scansioni automatiche)
 * non devono finire in un errore del server: un elenco dove serve un testo si
 * ignora, i caratteri illeggibili ricevono una risposta 400 chiara.
 */
final class CleanInput
{
    /** Parametri che sono sempre un testo solo: «q[]=x» non ha senso. */
    private const SINGLE = [
        'action', 'bug_id', 'bugnote_text', 'change_type', 'code', 'dest_bug_id', 'email', 'export', 'filter', 'filter_id',
        'key', 'password', 'q', 'search', 'sort_add', 'state', 'tag_string', 'time_tracking', 'token', 'user_to_add', 'username',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        // Il corpo JSON (API, MCP, Livewire) ha già i suoi controlli: qui solo indirizzo e moduli.
        foreach ($request->isJson() ? [$request->query] : [$request->query, $request->request] as $bag) {
            $input = $bag->all();
            foreach (self::SINGLE as $name) {
                if (is_array($input[$name] ?? null)) {
                    $bag->remove($name);
                }
            }
            array_walk_recursive($input, function (mixed $value, int|string $key): void {
                abort_unless(mb_check_encoding((string) $key, 'UTF-8') && (! is_string($value) || mb_check_encoding($value, 'UTF-8')), 400);
            });
        }

        return $next($request);
    }
}
