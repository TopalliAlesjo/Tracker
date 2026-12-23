<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Support\Locales;
use App\Support\Mail\SmtpProbe;
use App\Support\System\SystemSettings;
use DateTimeZone;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

/**
 * Indirizzo, lingua, fuso orario ed email: campi condivisi da installazione e
 * Gestisci → Impostazioni. La vista è livewire/partials/system-settings-*.
 *
 * @phpstan-import-type MailSettings from SystemSettings
 */
trait EditsSystemSettings
{
    public string $siteUrl = '';

    public string $timezone = '';

    /** Lingua predefinita dell'installazione */
    public string $language = '';

    /** smtp | env | none */
    public string $mailMode = 'smtp';

    public string $mailHost = '';

    public string $mailPort = '587';

    /** starttls | tls | none */
    public string $mailEncryption = 'starttls';

    public string $mailUsername = '';

    public string $mailPassword = '';

    /** Password già scritta, cifrata: in chiaro non resta nello stato della pagina. */
    #[Locked]
    public string $mailSecret = '';

    public string $mailFromAddress = '';

    public string $mailFromName = '';

    #[Locked]
    public string $mailTested = '';

    /** Casella «Tracker invia email». Lo stato voluto arriva dalla pagina. */
    public function toggleMail(bool $enabled): void
    {
        $this->mailMode = ! $enabled ? 'none' : (SystemSettings::envSendsMail() ? 'env' : 'smtp');
        $this->mailTested = '';
        $this->resetErrorBag();
    }

    /** Porta abituale della cifratura scelta, se non ne è stata scritta una diversa. */
    public function updatedMailEncryption(): void
    {
        if (in_array($this->mailPort, ['', '25', '465', '587'], true)) {
            $this->mailPort = ['tls' => '465', 'none' => '25'][$this->mailEncryption] ?? '587';
        }
    }

    private function fillSystemSettings(): void
    {
        $this->siteUrl = rtrim((string) config('app.url'), '/');
        $this->timezone = (string) config('tracker.general.timezone');
        $this->language = Locales::default();
    }

    /** @return array{siteUrl: string, timezone: string, language: string} */
    private function validateSite(): array
    {
        $this->siteUrl = rtrim(trim($this->siteUrl), '/');

        /** @var array{siteUrl: string, timezone: string, language: string} */
        return $this->validate([
            'siteUrl' => ['required', 'string', 'max:200', 'url:http,https', 'regex:/^[^?#]+$/'],
            'timezone' => ['required', Rule::in(DateTimeZone::listIdentifiers())],
            'language' => ['required', Rule::in(array_keys(Locales::all()))],
        ], [], ['siteUrl' => __('indirizzo'), 'timezone' => __('fuso orario'), 'language' => __('lingua')]);
    }

    /**
     * Controlla i campi e mette al sicuro la password; non si collega al server.
     *
     * @return MailSettings
     */
    private function validateMail(): array
    {
        foreach (['mailHost', 'mailPort', 'mailUsername', 'mailFromAddress', 'mailFromName'] as $field) {
            $this->{$field} = trim($this->{$field});
        }

        $modes = SystemSettings::envSendsMail() ? ['smtp', 'env', 'none'] : ['smtp', 'none'];
        $this->validate(['mailMode' => ['required', Rule::in($modes)]], [], ['mailMode' => __('invio')]);
        if ($this->mailMode !== 'smtp') {
            return ['mode' => $this->mailMode];
        }

        $this->validate([
            'mailHost' => ['required', 'string', 'max:191', 'regex:/^[A-Za-z0-9.:_-]+$/'],
            'mailPort' => ['required', 'integer', 'between:1,65535'],
            'mailEncryption' => ['required', Rule::in(['starttls', 'tls', 'none'])],
            'mailUsername' => ['nullable', 'string', 'max:191'],
            'mailPassword' => [$this->mailUsername !== '' && $this->mailSecret === '' ? 'required' : 'nullable', 'string', 'max:500'],
            'mailFromAddress' => ['required', 'string', 'email', 'max:191'],
            'mailFromName' => ['required', 'string', 'max:100'],
        ], [], [
            'mailHost' => 'server', 'mailPort' => __('porta'), 'mailEncryption' => __('cifratura'), 'mailUsername' => __('nome utente'),
            'mailPassword' => 'password', 'mailFromAddress' => __('indirizzo del mittente'), 'mailFromName' => __('nome del mittente'),
        ]);

        if ($this->mailPassword !== '') {
            $this->mailSecret = Crypt::encryptString($this->mailPassword);
            $this->reset('mailPassword');
        }

        return [
            'mode' => 'smtp', 'host' => $this->mailHost, 'port' => (int) $this->mailPort, 'encryption' => $this->mailEncryption,
            'username' => $this->mailUsername, 'password' => $this->mailSecret === '' ? '' : Crypt::decryptString($this->mailSecret),
            'from_address' => $this->mailFromAddress, 'from_name' => $this->mailFromName,
        ];
    }

    /** @param  MailSettings  $mail */
    private function connectMail(array $mail): void
    {
        if ($mail['mode'] === 'smtp') {
            $this->tryMail(fn (SmtpProbe $probe) => $probe->connect(SystemSettings::mailer($mail)));
        }
    }

    private function sendTestMail(string $to): void
    {
        $this->mailTested = '';
        $mail = $this->validateMail();
        if ($mail['mode'] === 'none') {
            return;
        }
        $env = SystemSettings::envMail();
        $mailer = $mail['mode'] === 'smtp' ? SystemSettings::mailer($mail) : (array) data_get($env, 'mailers.'.$env['default']);
        $this->tryMail(fn (SmtpProbe $probe) => $probe->send(
            $mailer,
            $mail['from_address'] ?? (string) data_get($env, 'from.address'),
            $mail['from_name'] ?? (string) data_get($env, 'from.name'),
            $to,
        ));
        $this->mailTested = $to;
    }

    /** @param  callable(SmtpProbe): void  $action */
    private function tryMail(callable $action): void
    {
        try {
            $action(app(SmtpProbe::class));
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['mail' => __('Il server di posta non accetta il collegamento: :error', ['error' => Str::limit($e->getMessage(), 300)])]);
        }
    }

    /** @return array<string, mixed> */
    private function systemSettingsViewData(): array
    {
        return ['timezones' => DateTimeZone::listIdentifiers(), 'envSendsMail' => SystemSettings::envSendsMail()];
    }
}
