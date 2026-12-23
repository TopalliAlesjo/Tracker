<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Auth\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Per i ruoli in two_factor_required_roles la verifica in due passaggi va
 * attivata prima di usare Tracker.
 */
final class EnsureTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->hasTwoFactor() && TwoFactor::requiredFor($user)
            && ! $request->routeIs('account.two-factor', 'account.two-factor.*', 'logout', 'account.password')) {
            return $request->expectsJson()
                ? response()->json(['message' => __('Attiva la verifica in due passaggi.')], 403)
                : redirect()->route('account.two-factor');
        }

        return $next($request);
    }
}
