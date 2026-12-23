<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Locales;
use App\Support\Roles;
use App\Support\Statuses\StatusSetRepository;
use App\Support\Statuses\StatusSetRules;
use DateTimeZone;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Controlla config/tracker/*.php con le stesse regole usate dall'interfaccia.
 * Da eseguire in CI e prima di "php artisan config:cache" al deploy.
 */
#[Signature('tracker:check-config')]
#[Description('Verifica ruoli, MCP, campi, recap, notifiche e insiemi di stati in config/tracker')]
final class CheckTrackerConfig extends Command
{
    public function handle(StatusSetRepository $repository): int
    {
        $errors = [...$this->generalErrors(), ...$this->roleErrors(), ...$this->mcpErrors(), ...$this->ticketErrors(), ...$this->presetErrors($repository)];

        // Solo un avviso: senza authserv_id le email si rifiutano, ma il resto di Tracker deve partire.
        if ($this->mailMisconfigured()) {
            $this->components->warn('mail.php: tutte le email in entrata verranno rifiutate finché manca authserv_id (TRACKER_MAIL_IN_AUTHSERV_ID), il nome del proprio server di posta in Authentication-Results.');
        }

        foreach ($errors as $error) {
            $this->components->error($error);
        }

        if ($errors !== []) {
            return self::FAILURE;
        }

        $this->components->info('Configurazione valida.');

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function generalErrors(): array
    {
        $timezone = config('tracker.general.timezone');

        if (! is_string($timezone) || ! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            return ['general.php: timezone non valido (es. Europe/Rome).'];
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function roleErrors(): array
    {
        $errors = [];
        $roles = config('tracker.roles');

        if (! is_array($roles) || $roles === []) {
            return ['roles.php: nessun ruolo definito.'];
        }

        foreach ($roles as $key => $role) {
            if (! is_string($key) || preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1) {
                $errors[] = "roles.php: chiave «{$key}» non valida (minuscole, cifre, underscore).";
            }

            if (trim((string) Locales::pick($role['label'] ?? [])) === '') {
                $errors[] = "roles.php: «{$key}» non ha un'etichetta.";
            }

            if (! is_array($role['can'] ?? null) || array_filter($role['can'], 'is_string') !== $role['can']) {
                $errors[] = "roles.php: «{$key}».can deve essere un elenco di permessi.";

                continue;
            }

            foreach (array_diff($role['can'], ['*', ...Roles::PERMISSIONS]) as $unknown) {
                $errors[] = "roles.php: «{$key}» ha un permesso sconosciuto «{$unknown}». Validi: ".implode(', ', Roles::PERMISSIONS).'.';
            }
        }

        $installRole = (string) config('tracker.general.install_role');

        if (! Roles::exists($installRole) || ! Roles::allows($installRole, 'statuses.manage')) {
            $errors[] = "general.php: install_role «{$installRole}» deve esistere e poter gestire gli stati.";
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private function ticketErrors(): array
    {
        $errors = [];

        foreach (['priorities' => 'default_priority', 'severities' => 'default_severity'] as $list => $default) {
            $values = config("tracker.fields.$list");
            if (! is_array($values) || $values === [] || array_filter(array_keys($values), 'is_int') !== array_keys($values)) {
                $errors[] = "fields.php: «{$list}» deve essere un elenco valore numerico => etichetta.";
            } elseif (! array_key_exists((int) config("tracker.fields.$default"), $values)) {
                $errors[] = "fields.php: «{$default}» non è tra i valori di «{$list}».";
            }
        }

        $presetKeys = [];
        foreach ((array) config('tracker.statuses.presets', []) as $preset) {
            $presetKeys = [...$presetKeys, ...array_keys((array) ($preset['statuses'] ?? []))];
        }
        foreach ((array) config('tracker.recap.statuses', []) as $key) {
            if ($presetKeys !== [] && ! in_array($key, $presetKeys, true)) {
                $errors[] = "recap.php: lo stato «{$key}» non esiste nel preset degli stati.";
            }
        }

        foreach ([...(array) config('tracker.dashboard.release_statuses', []), ...array_keys((array) config('tracker.dashboard.next_steps', []))] as $key) {
            if ($presetKeys !== [] && ! in_array($key, $presetKeys, true)) {
                $errors[] = "dashboard.php: lo stato «{$key}» non esiste nel preset degli stati.";
            }
        }
        foreach ((array) config('tracker.dashboard.max_days', []) as $from => $days) {
            if (! is_int($from) || ! is_int($days) || $days < 1) {
                $errors[] = 'dashboard.php: max_days deve essere un elenco priorità => giorni (numeri interi positivi).';
                break;
            }
        }

        foreach ((array) config('tracker.notifications.events', []) as $event => $definition) {
            if (! in_array($definition['default'] ?? null, ['immediate', 'digest', 'app', 'never'], true)) {
                $errors[] = "notifications.php: «{$event}».default deve essere immediate, digest, app o never.";
            }
        }

        if (preg_match('/^\d{2}:\d{2}$/', (string) config('tracker.notifications.digest_time')) !== 1) {
            $errors[] = 'notifications.php: digest_time deve essere nel formato HH:MM.';
        }

        return $errors;
    }

    private function mailMisconfigured(): bool
    {
        return (filled(config('tracker.mail.token')) || (int) config('tracker.mail.project_id') > 0)
            && config('tracker.mail.require_authentication') && blank(config('tracker.mail.authserv_id'));
    }

    /**
     * @return list<string>
     */
    private function mcpErrors(): array
    {
        $errors = [];
        $lifetimes = config('tracker.mcp.token_lifetimes');

        if (! is_array($lifetimes) || $lifetimes === [] || array_filter($lifetimes, fn ($days): bool => is_int($days) && $days > 0) !== $lifetimes) {
            $errors[] = 'mcp.php: token_lifetimes deve essere un elenco di giorni (numeri interi positivi).';
        }

        $perMinute = config('tracker.mcp.requests_per_minute');

        if (! is_int($perMinute) || $perMinute < 1) {
            $errors[] = 'mcp.php: requests_per_minute deve essere un numero intero positivo.';
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private function presetErrors(StatusSetRepository $repository): array
    {
        $errors = [];
        $presets = $repository->presets();

        if (! array_key_exists((string) config('tracker.statuses.default_preset'), $presets)) {
            $errors[] = 'statuses.php: default_preset non corrisponde a nessun preset.';
        }

        foreach (array_keys($presets) as $name) {
            $rows = $repository->fromPreset($name);
            $validator = StatusSetRules::validator($rows);

            foreach ($validator->errors()->messages() as $field => $messages) {
                $errors[] = "statuses.php [{$name}] ".$this->describe($field, $rows).': '.implode(' ', $messages);
            }

            foreach (StatusSetRules::warnings($rows) as $warning) {
                $this->components->warn("statuses.php [{$name}] {$warning}");
            }
        }

        return $errors;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function describe(string $field, array $rows): string
    {
        if (preg_match('/^rows\.(\d+)\.(.+)$/', $field, $match) === 1) {
            return ($rows[(int) $match[1]]['key'] ?? '?').'.'.$match[2];
        }

        return $field;
    }
}
