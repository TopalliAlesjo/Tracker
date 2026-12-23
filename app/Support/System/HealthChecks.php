<?php

declare(strict_types=1);

namespace App\Support\System;

use App\Http\Controllers\SystemStatusController;
use App\Models\Attachment;
use App\Models\User;
use App\Models\Webhook;
use App\Support\Locales;
use App\Support\Tickets\AttachmentStore;
use Illuminate\Foundation\Application;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Controlli sul funzionamento di Tracker, usati da «Stato del sistema» e dalla
 * Panoramica. Ogni controllo dice com'è, e se qualcosa non va come risolvere.
 *
 * @phpstan-type Check array{key: string, label: string, state: 'ok'|'warning'|'error', detail: string, fix: string|null, command: string|null}
 */
final class HealthChecks
{
    /**
     * Tutti i controlli, riuniti per argomento.
     *
     * @return array<string, list<Check>>
     */
    public static function groups(): array
    {
        return [
            'Applicazione' => [self::application(), self::debug(), self::address(), self::database(), self::twoFactor()],
            'Attività in secondo piano' => [self::scheduler(), self::queue(), self::failedJobs()],
            'Email e integrazioni' => [self::email(), self::webhooks()],
            'File' => [self::storage(), self::attachments()],
        ];
    }

    /**
     * Solo i controlli da sistemare (senza quelli puramente informativi, che
     * leggono più dati).
     *
     * @return list<Check>
     */
    public static function problems(): array
    {
        return array_values(array_filter(
            [self::debug(), self::address(), self::scheduler(), self::queue(), self::failedJobs(), self::email(), self::webhooks(), self::storage()],
            fn (array $check): bool => $check['state'] !== 'ok',
        ));
    }

    /** @return Check */
    private static function application(): array
    {
        return self::check('app', __('Applicazione'), 'ok', sprintf(__('PHP %s, Laravel %s, ambiente «%s»'), PHP_VERSION, Application::VERSION, app()->environment()));
    }

    /** @return Check */
    private static function debug(): array
    {
        return config('app.debug') && app()->isProduction()
            ? self::check('debug', __('Modalità debug'), 'error', __('Accesa: in caso di errore mostra dettagli interni a chiunque.'), (string) __('Imposta APP_DEBUG=false nel file .env e riavvia l\'applicazione.'))
            : self::check('debug', __('Modalità debug'), 'ok', config('app.debug') ? __('Accesa (va bene: non è un ambiente di produzione)') : __('Spenta'));
    }

    /** @return Check */
    private static function address(): array
    {
        $url = (string) config('app.url');
        $insecure = app()->isProduction() && ! str_starts_with($url, 'https://');

        return self::check('address', __('Indirizzo'), $insecure ? 'warning' : 'ok', $insecure ? __(':url — senza HTTPS le password viaggiano in chiaro.', ['url' => $url]) : $url,
            $insecure ? (string) __('Attiva HTTPS sul server e aggiorna l\'indirizzo in Gestisci → Impostazioni.') : null);
    }

    /** @return Check */
    private static function database(): array
    {
        try {
            DB::select('select 1');

            return self::check('database', 'Database', 'ok', __('Collegato: :driver, «:name»', ['driver' => DB::connection()->getDriverName(), 'name' => DB::connection()->getDatabaseName()]));
        } catch (Throwable $e) {
            return self::check('database', 'Database', 'error', Str::limit($e->getMessage(), 200), (string) __('Controlla che il database sia avviato e i dati DB_* nel file .env.'));
        }
    }

    /** @return Check */
    private static function twoFactor(): array
    {
        $active = User::query()->where('is_active', true)->count();
        $protected = User::query()->where('is_active', true)->whereNotNull('two_factor_confirmed_at')->count();

        return self::check('two_factor', __('Verifica in due passaggi'), 'ok', __('Usata da :count utenti attivi su :total', ['count' => $protected, 'total' => $active]));
    }

    /** @return Check */
    private static function scheduler(): array
    {
        $beat = Cache::get(SystemStatusController::HEARTBEAT);
        $last = $beat !== null ? Carbon::parse((string) $beat) : null;
        $running = $last !== null && $last->diffInMinutes(now()) <= 5;

        if ($running) {
            return self::check('scheduler', __('Scheduler (attività programmate)'), 'ok', __('In funzione, ultimo battito :when', ['when' => $last->diffForHumans()]));
        }

        return self::check('scheduler', __('Scheduler (attività programmate)'), 'error',
            $last !== null ? __('Fermo, ultimo battito :when', ['when' => $last->diffForHumans()]) : __('Fermo: mai eseguito'),
            __('Finché è fermo non partono i riepiloghi via email, gli avvisi sulle anomalie ferme e le pulizie. Avvia il servizio «scheduler», oppure questo comando.'),
            'php artisan schedule:work');
    }

    /** @return Check */
    private static function queue(): array
    {
        $queue = (string) config('queue.default');
        if ($queue === 'sync') {
            return self::check('queue', __('Coda dei lavori'), 'warning', __('Non usata: email e webhook rallentano le pagine.'), __('Imposta QUEUE_CONNECTION=database nel file .env e avvia il servizio «worker».'), 'php artisan queue:work');
        }
        $pending = $queue === 'database' && Schema::hasTable('jobs') ? DB::table('jobs')->count() : null;
        $stuck = $pending !== null && $pending > 100;

        return self::check('queue', __('Coda dei lavori'), $stuck ? 'warning' : 'ok',
            $pending === null ? __('Gestita da «:name»', ['name' => $queue]) : trans_choice('{0} Nessun lavoro in attesa|{1} :count lavoro in attesa|[2,*] :count lavori in attesa', $pending),
            $stuck ? (string) __('Email e webhook si accumulano: controlla che il servizio «worker» sia avviato.') : null, $stuck ? 'php artisan queue:work' : null);
    }

    /** @return Check */
    private static function failedJobs(): array
    {
        $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $last = $failed > 0 ? DB::table('failed_jobs')->latest('failed_at')->first(['failed_at', 'exception']) : null;
        if ($last === null) {
            return self::check('failed_jobs', __('Lavori falliti'), 'ok', __('Nessuno'));
        }

        return self::check('failed_jobs', __('Lavori falliti'), 'warning',
            trans_choice('{1} :count email o chiamata non partita|[2,*] :count email o chiamate non partite', $failed).', '.__('l\'ultima :when', ['when' => Carbon::parse((string) $last->failed_at)->diffForHumans()]).': '.Str::limit(strtok((string) $last->exception, "\n") ?: '', 160),
            __('Risolvi la causa indicata, poi riprova con questo comando (per scartarli: php artisan queue:flush).'), 'php artisan queue:retry all');
    }

    /** @return Check */
    private static function email(): array
    {
        $mailer = (string) config('mail.default');
        $fake = in_array($mailer, ['log', 'array'], true);
        $detail = ($fake
            ? __('Non vengono spedite (invio «:mailer», solo per le prove), mittente :from', ['mailer' => $mailer, 'from' => config('mail.from.address')])
            : __('Spedite con «:mailer», mittente :from', ['mailer' => $mailer, 'from' => config('mail.from.address')]))
            .(config('tracker.notifications.enabled') ? '' : __('. Le notifiche sono disattivate'));

        return self::check('email', 'Email', $fake && app()->isProduction() ? 'warning' : 'ok', $detail,
            $fake && app()->isProduction() ? (string) __('Indica un server di posta in Gestisci → Impostazioni.') : null);
    }

    /** @return Check */
    private static function webhooks(): array
    {
        $active = Webhook::query()->where('is_active', true)->count();
        $broken = Webhook::query()->where('is_active', true)->whereNotNull('last_error')->orderBy('name')->pluck('name');

        return $broken->isEmpty()
            ? self::check('webhooks', __('Webhook'), 'ok', trans_choice('{0} Nessuno attivo|{1} :count attivo, senza errori|[2,*] :count attivi, senza errori', $active))
            : self::check('webhooks', __('Webhook'), 'warning', __('Ultima chiamata non riuscita:').' '.$broken->take(3)->map(fn (string $name): string => "«{$name}»")->implode(', ').($broken->count() > 3 ? ' '.__('e altri :count', ['count' => $broken->count() - 3]) : ''),
                __('Apri Gestisci → Webhook: accanto a ogni webhook trovi l\'errore e «Invia prova».'));
    }

    /** @return Check */
    private static function storage(): array
    {
        $writable = is_writable(storage_path());

        return self::check('storage', __('Cartella dei dati'), $writable ? 'ok' : 'error', $writable ? __('Scrivibile') : __('Non scrivibile: :path', ['path' => storage_path()]),
            $writable ? null : (string) __('Dai all\'utente del server web il permesso di scrivere in questa cartella: senza, gli allegati non si salvano.'));
    }

    /** @return Check */
    private static function attachments(): array
    {
        return self::check('attachments', __('Allegati'), 'ok', trans_choice('{0} Nessun file|{1} :count file|[2,*] :count file', Attachment::query()->count())
            .', '.self::bytes((int) Attachment::query()->sum('size')).' '.__('sul disco «:name»', ['name' => AttachmentStore::disk()]));
    }

    /**
     * @param  'ok'|'warning'|'error'  $state
     * @return Check
     */
    private static function check(string $key, string $label, string $state, string $detail, ?string $fix = null, ?string $command = null): array
    {
        return ['key' => $key, 'label' => $label, 'state' => $state, 'detail' => $detail, 'fix' => $fix, 'command' => $command];
    }

    private static function bytes(int $bytes): string
    {
        $size = (float) $bytes;
        foreach (['byte', 'KB', 'MB'] as $unit) {
            if ($size < 1024) {
                return Locales::number($size, $unit === 'byte' ? 0 : 1).' '.$unit;
            }
            $size /= 1024;
        }

        return Locales::number($size, 1).' GB';
    }
}
