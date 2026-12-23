<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un utente disattivato perde subito l'accesso, anche con la sessione aperta.
 */
final class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $boundIp = $request->hasSession() ? $request->session()->get('secure_session_ip') : null;
        $wrongIp = is_string($boundIp) && $boundIp !== $request->ip();

        if ($user instanceof User && (! $user->is_active || $wrongIp)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['username' => $wrongIp
                ? __('La sessione è valida solo dall\'indirizzo IP da cui hai effettuato l\'accesso.')
                : __('Utenza disattivata.')]);
        }

        return $next($request);
    }
}
