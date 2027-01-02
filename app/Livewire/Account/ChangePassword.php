<?php

declare(strict_types=1);

namespace App\Livewire\Account;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Cambio password obbligatorio al primo accesso (password scelta dall'amministratore).
 */
#[Layout('layouts.app')]
#[Title('Cambia la password')]
final class ChangePassword extends Component
{
    public string $newPassword = '';

    public string $newPasswordConfirmation = '';

    public function mount(): void
    {
        if (! $this->user()->must_change_password) {
            $this->redirectRoute('account');
        }
    }

    public function save(): void
    {
        $user = $this->user();
        // Qui non si chiede la password attuale: vale solo per il cambio obbligatorio, anche
        // se il modulo è stato aperto prima o da un altro utente.
        abort_unless($user->must_change_password, 403);

        $this->validate([
            'newPassword' => ['required', 'string', Password::min(12), 'same:newPasswordConfirmation'],
        ], ['newPassword.same' => __('Le due password non coincidono.')], ['newPassword' => __('nuova password')]);

        if (Hash::check($this->newPassword, $user->password)) {
            $this->addError('newPassword', __('Scegli una password diversa da quella ricevuta.'));

            return;
        }

        $user->forceFill(['password' => $this->newPassword, 'must_change_password' => false])->save();
        // Questa sessione resta valida (AuthenticateSession confronta l'hash della password).
        session()->put('password_hash_'.Auth::getDefaultDriver(), $user->getAuthPassword());
        $user->revokeAccess(session()->getId());

        session()->flash('status', __('Password impostata. Benvenuto!'));
        $this->redirectRoute('home');
    }

    public function render(): View
    {
        return view('livewire.account.change-password');
    }

    private function user(): User
    {
        $user = Auth::user();
        assert($user instanceof User);

        return $user;
    }
}
