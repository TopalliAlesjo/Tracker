<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Models\User;
use App\Support\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Ultimo passo di ogni accesso (password, verifica in due passaggi, accesso
 * singolo): sessione nuova, password già confermata, IP vincolato se richiesto.
 */
final class CompleteLogin
{
    public static function run(Request $request, User $user, bool $remember, bool $secureSession): RedirectResponse
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        // Appena entrati, Gestisci non chiede di nuovo la password (come il vecchio tracker).
        $request->session()->passwordConfirmed();
        // «Consenti l'uso della sessione solo da questo indirizzo IP» (EnsureActiveUser lo controlla).
        $request->session()->put('secure_session_ip', $secureSession ? $request->ip() : null);
        // La lingua scelta nella pagina di accesso resta, se l'utente non ne ha già una.
        $language = Locales::valid($request->cookie(Locales::COOKIE));
        if ($language !== null && ! isset($user->preferences['account']['language'])) {
            $user->updatePreferences(static fn (array $preferences): array => ['account' => ['language' => $language] + (array) ($preferences['account'] ?? [])] + $preferences);
        }
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('home'));
    }
}
