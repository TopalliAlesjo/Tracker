<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use App\Support\Auth\CompleteLogin;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class LoginController extends Controller
{
    /** Messaggio del vecchio tracker ($s_login_error): non dice se l'utente esiste. */
    private const LOGIN_ERROR = 'L\'account potrebbe essere stato disabilitato o bloccato oppure potresti aver immesso un nome e/o una password errata.';

    /**
     * login_page.php: primo passo, nome utente.
     */
    public function show(): View
    {
        return view('auth.login');
    }

    /**
     * login_password_page.php: secondo passo, password. Si mostra per qualunque
     * nome, esistente o no, come nel vecchio tracker. Il nome resta nella sessione:
     * così la pagina si può ricaricare e cambiare lingua.
     */
    public function password(Request $request): View|RedirectResponse
    {
        if ($request->isMethod('post')) {
            $request->session()->put('login.username', mb_substr(trim($request->string('username')->toString()), 0, 191));
        }
        $username = (string) $request->session()->get('login.username', '');

        return $username === '' ? redirect()->route('login') : view('auth.login-password', ['username' => $username]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:191'],
            'password' => ['required', 'string', 'max:1024'],
        ]);
        $data['login'] = $data['username'];

        // Due limiti: 5 tentativi per account e indirizzo, 20 per indirizzo su
        // qualunque account (contro chi prova molti nomi utente).
        $throttleKey = Str::lower($data['login']).'|'.$request->ip();
        $ipKey = 'login-ip|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5) || RateLimiter::tooManyAttempts($ipKey, 20)) {
            $seconds = max(RateLimiter::availableIn($throttleKey), RateLimiter::availableIn($ipKey));

            return redirect()->route('login', ['username' => $data['username']])->withErrors([
                'username' => __('Troppi tentativi. Riprova tra :seconds secondi.', ['seconds' => $seconds]),
            ]);
        }

        $field = str_contains($data['login'], '@') ? 'email' : 'username';
        $user = User::query()->where($field, $data['login'])->first();

        if ($user === null || ! $user->is_active || ! $this->passwordMatches($user, $data['password'])) {
            RateLimiter::hit($throttleKey, 60);
            RateLimiter::hit($ipKey, 60);
            Audit::log('login.failed', $user, ['login' => Str::limit($data['login'], 80)]);

            return redirect()->route('login', ['username' => $data['username']])->withErrors(['username' => __(self::LOGIN_ERROR)]);
        }

        RateLimiter::clear($throttleKey);

        // Verifica in due passaggi: la sessione si apre solo dopo il codice.
        if ($user->hasTwoFactor()) {
            $request->session()->regenerate();
            $request->session()->put('login.two_factor', [
                'user_id' => $user->id, 'remember' => $request->boolean('perm_login'),
                'secure' => $request->boolean('secure_session'), 'expires' => now()->addMinutes(5)->getTimestamp(),
            ]);

            return redirect()->route('login.two-factor');
        }

        return CompleteLogin::run($request, $user, $request->boolean('perm_login'), $request->boolean('secure_session'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * Password di Tracker (bcrypt) o, per gli utenti importati che non hanno
     * ancora fatto accesso, l'hash MD5 del vecchio tracker: se corrisponde viene
     * sostituito subito con bcrypt e l'MD5 eliminato.
     */
    private function passwordMatches(User $user, string $password): bool
    {
        if ($user->legacy_password !== null) {
            if (! hash_equals(strtolower($user->legacy_password), md5($password))) {
                return false;
            }

            $user->forceFill(['password' => $password, 'legacy_password' => null])->save();
            Audit::log('login.legacy_password', $user);

            return true;
        }

        return Hash::check($password, $user->password);
    }
}
