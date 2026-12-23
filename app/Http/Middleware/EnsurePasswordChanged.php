<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chi ha una password scelta dall'amministratore deve cambiarla prima di continuare.
 */
final class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->must_change_password && ! $request->routeIs('account.password', 'logout')) {
            return $request->expectsJson()
                ? response()->json(['message' => __('Devi cambiare la password.')], 403)
                : redirect()->route('account.password');
        }

        return $next($request);
    }
}
