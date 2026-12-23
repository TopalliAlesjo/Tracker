<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * «Password dimenticata» e impostazione della password da link (anche per gli inviti).
 */
final class PasswordResetController extends Controller
{
    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        // Come lost_pwd.php del vecchio tracker: servono nome utente ed email dell'account.
        $request->validate([
            'username' => ['required', 'string', 'max:191'],
            'email' => ['required', 'email', 'max:191'],
        ]);

        // Stessa risposta che l'account esista o no: non si rivela chi è registrato.
        $user = User::query()
            ->where('username', $request->string('username')->toString())
            ->where('email', $request->string('email')->toString())
            ->where('is_active', true)
            ->first();
        if ($user !== null) {
            Password::broker()->sendResetLink(['email' => $user->email]);
        }

        return back()->with('status', __('Se i dati indicati corrispondono ad un account valido, ti verrà inviato via email un indirizzo URL speciale che contiene un codice di convalida per il tuo account.'));
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
            'invite' => $request->boolean('invite'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)],
        ], attributes: ['password' => 'password']);

        // Gli inviti usano un broker con tabella e durata propri (config/auth.php).
        $broker = $request->boolean('invite') ? 'invites' : 'users';

        $status = Password::broker($broker)->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'legacy_password' => null, 'must_change_password' => false])->save();
                $user->revokeAccess();
                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->withErrors(['email' => __('Il link non è valido o è scaduto. Richiedine uno nuovo.')]);
        }

        return redirect()->route('login')->with('status', __('Password impostata. Ora puoi accedere.'));
    }
}
