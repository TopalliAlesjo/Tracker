<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Riautenticazione prima delle pagine di Gestisci ($g_reauthentication del
 * vecchio tracker): dopo 5 minuti dall'ultima conferma si chiede di nuovo la password.
 */
final class ReauthenticateController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();
        assert($user instanceof User);

        return view('auth.reauthenticate', ['username' => $user->username]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        assert($user instanceof User);
        $key = 'reauth|'.$user->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['password' => __('Troppi tentativi. Riprova tra :seconds secondi.', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        if (! Hash::check($request->string('password')->toString(), $user->password)) {
            RateLimiter::hit($key, 60);

            return back()->withErrors(['password' => __('L\'account potrebbe essere stato disabilitato o bloccato oppure potresti aver immesso un nome e/o una password errata.')]);
        }

        RateLimiter::clear($key);
        $request->session()->passwordConfirmed();

        return redirect()->intended(route('manage'));
    }
}
