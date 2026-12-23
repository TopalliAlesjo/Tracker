<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Link per impostare la password: recupero («Password dimenticata») o invito di un nuovo utente.
 */
final class ResetPasswordNotification extends Notification
{
    public function __construct(public string $token, public bool $invite = false) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $url = route('password.reset', array_filter(['token' => $this->token, 'email' => $notifiable->email, 'invite' => $this->invite ? 1 : null]));
        $minutes = (int) config($this->invite ? 'auth.passwords.invites.expire' : 'auth.passwords.users.expire', 60);

        $app = (string) config('app.name');
        [$subject, $intro, $action, $expiry] = $this->invite
            ? [__('Il tuo accesso a :app', ['app' => $app]), __('è stata creata un\'utenza per te. Scegli la password e puoi entrare.'), __('Imposta la password'),
                __('Il link vale :hours ore. Se scade, usa «Password dimenticata» nella pagina di accesso.', ['hours' => max(1, intdiv($minutes, 60))])]
            : [__('Nuova password per :app', ['app' => $app]), __('abbiamo ricevuto una richiesta di nuova password per la tua utenza.'), __('Imposta una nuova password'),
                __('Il link vale :minutes minuti. Se non l\'hai chiesto tu, ignora questa email: la password resta quella di prima.', ['minutes' => $minutes])];

        return (new MailMessage)
            ->subject($subject)
            ->action($action, $url)
            ->view(['mail.password', 'mail.text'], [
                'headline' => $subject, 'name' => $notifiable->name, 'username' => $notifiable->username, 'intro' => $intro, 'expiry' => $expiry, 'invite' => $this->invite,
                'textLines' => [__('Ciao :name,', ['name' => $notifiable->name]).' '.$intro, __('Nome utente: :username', ['username' => $notifiable->username]), $expiry],
            ]);
    }
}
