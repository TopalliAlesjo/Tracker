<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Import\LegacyImport;
use App\Support\Install\Installation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * Finché l'installazione non è completa, ogni pagina porta all'installazione e
 * le richieste API/MCP ricevono 503.
 */
final class EnsureInstalled
{
    public function __construct(private readonly Installation $installation) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->installation->isComplete()) {
            // Import dal vecchio tracker in corso: l'amministratore esiste già e può rientrare
            // per seguirlo o correggerlo (dopo l'accesso torna all'installazione).
            if ($request->routeIs('login', 'login.*', 'logout') && $this->importRequested()) {
                return $next($request);
            }

            abort_if($request->is('mcp') || $request->expectsJson(), 503, __('Tracker non ancora installato.'));

            return redirect()->route('install');
        }

        return $next($request);
    }

    private function importRequested(): bool
    {
        return Schema::hasTable('settings') && LegacyImport::state() !== null;
    }
}
