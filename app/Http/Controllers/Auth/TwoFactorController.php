<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use App\Support\Auth\CompleteLogin;
use App\Support\Auth\TwoFactor;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Verifica in due passaggi: codice all'accesso, attivazione e disattivazione
 * da Account. Il segreto si salva cifrato e vale solo dopo un codice corretto.
 */
final class TwoFactorController extends Controller
{
    /** Codici errati consecutivi prima di dover rifare l'accesso con la password. */
    private const MAX_ATTEMPTS = 5;

    /** Codici errati in 24 ore prima del blocco. */
    private const DAILY_LIMIT = 20;

    /** Secondo passo dell'accesso: codice dell'app o codice di recupero. */
    public function challenge(Request $request): View|RedirectResponse
    {
        return $this->pendingUser($request) === null ? redirect()->route('login') : view('auth.two-factor', ['title' => __('Verifica in due passaggi')]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if ($user === null) {
            return redirect()->route('login');
        }
        $request->validate(['code' => ['required', 'string', 'max:32']]);

        // Contro i tentativi a forza bruta: dopo MAX_ATTEMPTS errori si ricomincia
        // dalla password; oltre DAILY_LIMIT errori in un giorno l'accesso col
        // codice resta bloccato fino al giorno dopo.
        $key = 'two-factor|'.$user->id;
        $dayKey = 'two-factor-day|'.$user->id;
        if (RateLimiter::tooManyAttempts($dayKey, self::DAILY_LIMIT)) {
            $request->session()->forget('login.two_factor');

            return redirect()->route('login')->withErrors(['username' => __('Troppi codici errati: la verifica in due passaggi è bloccata per :hours ore. Se non sei stato tu, cambia la password.', ['hours' => (int) ceil(RateLimiter::availableIn($dayKey) / 3600)])]);
        }

        $code = trim($request->string('code')->toString());
        $step = TwoFactor::verify((string) $user->two_factor_secret, $code, $user->two_factor_last_step);
        if ($step !== null) {
            $user->forceFill(['two_factor_last_step' => $step])->save();
        } elseif (! $this->useRecoveryCode($user, $code)) {
            RateLimiter::hit($key, 900);
            RateLimiter::hit($dayKey, 86400);
            Audit::log('login.failed', $user, ['login' => $user->username, 'motivo' => 'codice di verifica']);

            if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
                RateLimiter::clear($key);
                $request->session()->forget('login.two_factor');

                return redirect()->route('login')->withErrors(['username' => __('Troppi codici errati. Accedi di nuovo con la password.')]);
            }

            return back()->withErrors(['code' => __('Codice non valido.')]);
        }

        RateLimiter::clear($key);
        RateLimiter::clear($dayKey);
        /** @var array{remember: bool, secure: bool} $pending */
        $pending = $request->session()->pull('login.two_factor');

        return CompleteLogin::run($request, $user, $pending['remember'], $pending['secure']);
    }

    /** Account → Verifica in due passaggi. */
    public function show(Request $request): View
    {
        $user = $this->user($request);
        $secret = $user->hasTwoFactor() ? null : $request->session()->get('two_factor.setup');
        if (! $user->hasTwoFactor() && ! is_string($secret)) {
            $secret = TwoFactor::generateSecret();
            $request->session()->put('two_factor.setup', $secret);
        }

        return view('account.two-factor', [
            'title' => __('Verifica in due passaggi'),
            'user' => $user,
            'secret' => $secret,
            'qr' => is_string($secret) ? TwoFactor::qrSvg(TwoFactor::otpauthUri($user, $secret)) : null,
            'recoveryCodes' => $request->session()->get('two_factor.codes'),
            'required' => TwoFactor::requiredFor($user),
        ]);
    }

    public function enable(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $request->validate(['code' => ['required', 'string', 'max:16']]);
        $secret = $request->session()->get('two_factor.setup');
        $step = is_string($secret) ? TwoFactor::verify($secret, $request->string('code')->toString()) : null;
        if ($step === null) {
            return back()->withErrors(['code' => __('Codice non valido: controlla l\'ora del telefono e riprova.')]);
        }

        $codes = TwoFactor::recoveryCodes();
        $user->forceFill([
            'two_factor_secret' => $secret, 'two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step,
            'two_factor_recovery_codes' => array_map(fn (string $c): string => Hash::make($c), $codes),
        ])->save();
        $request->session()->forget('two_factor.setup');
        Audit::log('user.two_factor_enabled', $user);

        return redirect()->route('account.two-factor')->with('two_factor.codes', $codes)
            ->with('status', __('Verifica in due passaggi attivata. Conserva i codici di recupero.'));
    }

    public function disable(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        abort_if(TwoFactor::requiredFor($user), 403, __('Per il tuo ruolo la verifica in due passaggi è obbligatoria.'));
        $request->validate(['password' => ['required', 'current_password']], ['password.current_password' => __('Password errata.')]);
        self::reset($user);
        Audit::log('user.two_factor_disabled', $user);

        return redirect()->route('account.two-factor')->with('status', __('Verifica in due passaggi disattivata.'));
    }

    public static function reset(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();
    }

    private function useRecoveryCode(User $user, string $code): bool
    {
        $codes = $user->two_factor_recovery_codes ?? [];
        foreach ($codes as $i => $hash) {
            if (Hash::check(strtolower($code), $hash)) {
                unset($codes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();
                Audit::log('user.two_factor_recovery', $user, ['rimasti' => count($codes)]);

                return true;
            }
        }

        return false;
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get('login.two_factor');
        if (! is_array($pending) || ($pending['expires'] ?? 0) < now()->getTimestamp()) {
            $request->session()->forget('login.two_factor');

            return null;
        }
        $user = User::query()->find((int) ($pending['user_id'] ?? 0));

        return $user instanceof User && $user->is_active && $user->hasTwoFactor() ? $user : null;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
