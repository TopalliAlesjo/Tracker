<?php

declare(strict_types=1);

namespace App\Support\System;

use App\Support\Locales;
use App\Support\Settings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Impostazioni scelte nell'installazione o in Gestisci → Impostazioni:
 * indirizzo, lingua, fuso orario e server di posta. Stanno nel database e valgono più
 * del file .env; TRACKER_SETTINGS_FROM_ENV=true le fa ignorare (utile per
 * rientrare se un indirizzo sbagliato impedisce l'accesso).
 *
 * @phpstan-type MailSettings array{mode: string, host?: string, port?: int, encryption?: string, username?: string, password?: string, from_address?: string, from_name?: string}
 */
final class SystemSettings
{
    private const URL = 'site.url';

    private const TIMEZONE = 'site.timezone';

    private const LOCALE = 'site.locale';

    private const MAIL = 'site.mail';

    /** @var array<string, mixed>|null configurazione «mail» del file .env, prima di applicare quella salvata */
    private static ?array $envMail = null;

    /**
     * Applica alla configurazione i valori salvati. Da chiamare all'avvio.
     *
     * @return bool se Tracker risulta installato
     */
    public static function apply(): bool
    {
        self::$envMail = (array) config('mail');

        // La cache della configurazione deve contenere solo i valori del file .env:
        // quelli salvati resterebbero validi anche dopo averli cambiati (e in chiaro).
        if (app()->runningConsoleCommand('config:cache', 'optimize')) {
            return false;
        }

        try {
            $saved = DB::table('settings')->whereIn('key', ['installed_at', self::URL, self::TIMEZONE, self::LOCALE, self::MAIL])->pluck('value', 'key')->all();
        } catch (Throwable) {
            // Prima dell'installazione la tabella (o il database) non c'è ancora.
            return false;
        }

        if (! config('tracker.general.settings_from_env')) {
            foreach ([self::URL => 'app.url', self::TIMEZONE => 'tracker.general.timezone'] as $key => $config) {
                if (filled($saved[$key] ?? null)) {
                    config([$config => (string) $saved[$key]]);
                }
            }
            if (($locale = Locales::valid($saved[self::LOCALE] ?? null)) !== null) {
                config(['tracker.general.locale' => $locale]);
                app()->setLocale($locale);
            }
            if (filled($saved[self::MAIL] ?? null)) {
                self::applyMail(self::decode((string) $saved[self::MAIL]));
            }
        }

        return isset($saved['installed_at']);
    }

    public static function saveSite(string $url, string $timezone, string $locale): void
    {
        $url = rtrim($url, '/');
        Settings::put(self::URL, $url);
        Settings::put(self::TIMEZONE, $timezone);
        Settings::put(self::LOCALE, $locale);
        config(['app.url' => $url, 'tracker.general.timezone' => $timezone, 'tracker.general.locale' => $locale]);
    }

    /** @param  MailSettings  $mail */
    public static function saveMail(array $mail): void
    {
        // Contiene la password del server di posta: cifrato con APP_KEY.
        Settings::put(self::MAIL, Crypt::encryptString((string) json_encode($mail, JSON_UNESCAPED_UNICODE)));
        self::applyMail($mail);
    }

    /** @return MailSettings|null null = mai salvate, vale il file .env */
    public static function mail(): ?array
    {
        $saved = Settings::get(self::MAIL);

        return filled($saved) ? self::decode((string) $saved) : null;
    }

    /**
     * I link generati usano sempre l'indirizzo configurato, mai l'header Host
     * della richiesta, che chiunque può falsificare (CVE-2024-23830).
     */
    public static function forceUrl(): void
    {
        $root = rtrim((string) config('app.url'), '/');
        if ($root !== '') {
            URL::forceRootUrl($root);
            if (str_starts_with($root, 'https://')) {
                URL::forceScheme('https');
            }
        }
    }

    /** Il file .env configura davvero un invio, o solo il registro delle prove? */
    public static function envSendsMail(): bool
    {
        return ! in_array((string) (self::envMail()['default'] ?? ''), ['log', 'array', ''], true);
    }

    /** @return array<string, mixed> */
    public static function envMail(): array
    {
        return self::$envMail ?? (array) config('mail');
    }

    /**
     * Configurazione di Laravel per il server SMTP indicato.
     *
     * @param  MailSettings  $mail
     * @return array<string, mixed>
     */
    public static function mailer(array $mail): array
    {
        $encryption = $mail['encryption'] ?? 'starttls';
        $username = (string) ($mail['username'] ?? '');

        return [
            'transport' => 'smtp',
            'url' => null,
            'scheme' => $encryption === 'tls' ? 'smtps' : 'smtp',
            'host' => $mail['host'] ?? '',
            'port' => (int) ($mail['port'] ?? 587),
            'username' => $username === '' ? null : $username,
            'password' => $username === '' ? null : ($mail['password'] ?? ''),
            'require_tls' => $encryption === 'starttls',
            'auto_tls' => $encryption !== 'none',
            'timeout' => 10,
            'local_domain' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost',
        ];
    }

    /** @param  MailSettings|null  $mail */
    private static function applyMail(?array $mail): void
    {
        if ($mail === null || $mail['mode'] === 'env') {
            config(['mail' => self::envMail()]);

            return;
        }
        if ($mail['mode'] === 'none') {
            config(['mail.default' => 'log']);

            return;
        }
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => self::mailer($mail),
            'mail.from.address' => $mail['from_address'] ?? '',
            'mail.from.name' => $mail['from_name'] ?? '',
        ]);
    }

    /** @return MailSettings|null */
    private static function decode(string $value): ?array
    {
        try {
            $mail = json_decode(Crypt::decryptString($value), true);
        } catch (Throwable $e) {
            // APP_KEY cambiata: la password non si può più leggere, si torna al file .env.
            report($e);

            return null;
        }

        if (! is_array($mail) || ! isset($mail['mode'])) {
            return null;
        }

        /** @var MailSettings $mail */
        return $mail;
    }
}
