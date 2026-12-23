<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use App\Support\Auth\CompleteLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * OpenID Connect, flusso «authorization code» con PKCE (config/tracker/sso.php).
 * L'ID token arriva direttamente dal token endpoint via TLS (OIDC Core 3.1.3.7):
 * si controllano emittente, destinatario, scadenza e nonce.
 */
final class SsoController extends Controller
{
    public static function enabled(): bool
    {
        return filled(config('tracker.sso.issuer')) && filled(config('tracker.sso.client_id'));
    }

    public function redirect(Request $request): RedirectResponse
    {
        abort_unless(self::enabled(), 404);
        try {
            $discovery = self::discovery();
        } catch (Throwable) {
            return redirect()->route('login')->withErrors(['username' => __('Accesso singolo non disponibile al momento.')]);
        }

        $state = Str::random(40);
        $nonce = Str::random(40);
        $verifier = Str::random(64);
        $request->session()->put('sso', ['state' => $state, 'nonce' => $nonce, 'verifier' => $verifier, 'remember' => $request->boolean('perm_login')]);

        return redirect()->away($discovery['authorization_endpoint'].'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('tracker.sso.client_id'),
            'redirect_uri' => route('login.sso.callback'),
            'scope' => config('tracker.sso.scopes'),
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986));
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless(self::enabled(), 404);
        $pending = $request->session()->pull('sso');
        $fail = fn (string $why) => redirect()->route('login')->withErrors(['username' => $why]);

        if (! is_array($pending) || ! hash_equals((string) $pending['state'], $request->string('state')->toString()) || ! $request->filled('code')) {
            return $fail(__('Accesso singolo non riuscito: richiesta scaduta o non valida. Riprova.'));
        }

        try {
            $discovery = self::discovery();
            $tokens = Http::asForm()->timeout(10)->post($discovery['token_endpoint'], [
                'grant_type' => 'authorization_code',
                'code' => $request->string('code')->toString(),
                'redirect_uri' => route('login.sso.callback'),
                'client_id' => config('tracker.sso.client_id'),
                'client_secret' => config('tracker.sso.client_secret'),
                'code_verifier' => $pending['verifier'],
            ])->throw()->json();
            $claims = self::idTokenClaims((string) ($tokens['id_token'] ?? ''), (string) $pending['nonce'], (string) $discovery['issuer']);
            $info = isset($discovery['userinfo_endpoint'])
                ? Http::withToken((string) ($tokens['access_token'] ?? ''))->timeout(10)->get($discovery['userinfo_endpoint'])->throw()->json()
                : [];
        } catch (Throwable $e) {
            report($e);

            return $fail(__('Accesso singolo non riuscito. Riprova o accedi con la password.'));
        }

        // Il soggetto dell'ID token e quello di userinfo devono coincidere.
        if (isset($info['sub']) && $info['sub'] !== $claims['sub']) {
            return $fail(__('Accesso singolo non riuscito. Riprova o accedi con la password.'));
        }
        $email = mb_strtolower(trim((string) ($info['email'] ?? $claims['email'] ?? '')));
        // Senza «email_verified» l'email non è garantita (es. Entra ID multi-tenant):
        // si accetta solo se l'amministratore si fida esplicitamente del provider.
        $verified = $info['email_verified'] ?? $claims['email_verified'] ?? (bool) config('tracker.sso.trust_unverified_email');
        $user = $email !== '' && ($verified === true || $verified === 'true')
            ? User::query()->whereRaw('lower(email) = ?', [$email])->where('is_active', true)->first()
            : null;
        if (! $user instanceof User) {
            Audit::log('login.failed', null, ['login' => Str::limit($email, 80), 'motivo' => 'accesso singolo']);

            return $fail(__('Nessun account attivo di Tracker con questa email verificata. Chiedi all\'amministratore.'));
        }

        // Al primo accesso l'account si lega al soggetto del provider: un'altra
        // identità con la stessa email non può più entrare al suo posto.
        $subject = (string) $claims['sub'];
        $user->updatePreferences(static fn (array $preferences): array => filled($preferences['sso_sub'] ?? null) ? $preferences : ['sso_sub' => $subject] + $preferences);
        $linked = $user->preferences['sso_sub'] ?? null;
        if (! is_string($linked) || ! hash_equals($linked, $subject)) {
            Audit::log('login.failed', $user, ['login' => $user->username, 'motivo' => 'accesso singolo: identità diversa']);

            return $fail(__('Accesso singolo non riuscito: questo account è collegato a un\'altra identità del provider.'));
        }

        if ($user->hasTwoFactor()) {
            $request->session()->regenerate();
            $request->session()->put('login.two_factor', ['user_id' => $user->id, 'remember' => (bool) $pending['remember'], 'secure' => false, 'expires' => now()->addMinutes(5)->getTimestamp()]);

            return redirect()->route('login.two-factor');
        }

        return CompleteLogin::run($request, $user, (bool) $pending['remember'], false);
    }

    /**
     * @return array<string, mixed>
     */
    private static function discovery(): array
    {
        $issuer = rtrim((string) config('tracker.sso.issuer'), '/');

        /** @var array<string, mixed> */
        return Cache::remember('sso.discovery.'.md5($issuer), 3600, function () use ($issuer): array {
            $data = Http::timeout(10)->get($issuer.'/.well-known/openid-configuration')->throw()->json();
            if (! is_array($data) || ! isset($data['authorization_endpoint'], $data['token_endpoint'], $data['issuer'])) {
                throw new RuntimeException(__('Configurazione OpenID non valida.'));
            }

            return $data;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private static function idTokenClaims(string $jwt, string $nonce, string $issuer): array
    {
        $parts = explode('.', $jwt);
        $claims = count($parts) === 3 ? json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), true), true) : null;
        $audience = (array) ($claims['aud'] ?? []);
        if (! is_array($claims)
            || rtrim((string) ($claims['iss'] ?? ''), '/') !== rtrim($issuer, '/')
            || ! in_array(config('tracker.sso.client_id'), $audience, true)
            || (int) ($claims['exp'] ?? 0) < time() - 60
            || ! hash_equals($nonce, (string) ($claims['nonce'] ?? ''))
            || ! isset($claims['sub'])) {
            throw new RuntimeException(__('ID token non valido.'));
        }

        return $claims;
    }
}
