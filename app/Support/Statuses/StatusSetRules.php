<?php

declare(strict_types=1);

namespace App\Support\Statuses;

use App\Enums\StatusType;
use App\Support\Locales;
use App\Support\Roles;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidatorInstance;

/**
 * Regole uniche per un insieme di stati, usate da installazione, pannello di
 * amministrazione e comando tracker:check-config.
 *
 * Gli errori bloccano il salvataggio; gli avvisi segnalano un workflow
 * probabilmente sbagliato ma lasciano salvare.
 *
 * @phpstan-import-type StatusRow from StatusSetRepository
 */
final class StatusSetRules
{
    /**
     * @param  array<int, StatusRow>  $rows
     *
     * @throws ValidationException
     */
    public static function validate(array $rows, string $prefix = 'rows'): void
    {
        self::validator($rows, $prefix)->validate();
    }

    /**
     * @param  array<int, StatusRow>  $rows
     */
    public static function validator(array $rows, string $prefix = 'rows'): ValidatorInstance
    {
        $uids = array_column($rows, 'uid');
        $primary = Locales::default();

        $rules = [
            $prefix => ['required', 'array', 'min:1', 'max:100'],
            "$prefix.*.uid" => ['required', 'string', 'max:64', 'distinct'],
            "$prefix.*.id" => ['nullable', 'integer', 'distinct'],
            "$prefix.*.legacy_id" => ['nullable', 'integer', 'min:1', 'max:65535', 'distinct'],
            "$prefix.*.key" => ['required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct'],
            "$prefix.*.color" => ['required', 'string', 'regex:/^#[0-9a-f]{6}$/'],
            "$prefix.*.type" => ['required', Rule::enum(StatusType::class)],
            "$prefix.*.is_initial" => ['boolean'],
            "$prefix.*.is_active" => ['boolean'],
            "$prefix.*.roles" => ['array'],
            "$prefix.*.roles.*" => ['string', Rule::in(Roles::keys())],
            "$prefix.*.next" => ['array'],
            "$prefix.*.next.*" => ['string', Rule::in($uids)],
        ];

        foreach (array_keys(Locales::all()) as $locale) {
            $rules["$prefix.*.labels.$locale"] = [$locale === $primary ? 'required' : 'nullable', 'string', 'max:60'];
        }

        $messages = [
            "$prefix.required" => __('Serve almeno uno stato.'),
            "$prefix.min" => __('Serve almeno uno stato.'),
            "$prefix.*.key.required" => __('Indica la chiave.'),
            "$prefix.*.key.regex" => __('Solo lettere minuscole, cifre e underscore, iniziando con una lettera.'),
            "$prefix.*.key.distinct" => __('Chiave già usata da un altro stato.'),
            "$prefix.*.legacy_id.distinct" => __('Numero del vecchio tracker già usato da un altro stato.'),
            "$prefix.*.labels.$primary.required" => __('Indica il nome.'),
            "$prefix.*.color.required" => __('Indica il colore.'),
            "$prefix.*.color.regex" => __('Colore non valido: usa il formato #rrggbb.'),
            "$prefix.*.type.*" => __('Tipo non valido.'),
            "$prefix.*.roles.*.in" => __('Ruolo sconosciuto: controlla config/tracker/roles.php.'),
            "$prefix.*.next.*.in" => __('Transizione verso uno stato inesistente.'),
        ];

        $validator = Validator::make([$prefix => $rows], $rules, $messages);

        $validator->after(function (ValidatorInstance $validator) use ($rows, $prefix): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            self::checkInitial($validator, $rows, $prefix);
            self::checkClosed($validator, $rows, $prefix);
            self::checkUniqueLabels($validator, $rows, $prefix);
            self::checkSelfTransitions($validator, $rows, $prefix);
        });

        return $validator;
    }

    /**
     * Problemi di workflow che non impediscono il salvataggio, come testo.
     *
     * @param  array<int, StatusRow>  $rows
     * @return list<string>
     */
    public static function warnings(array $rows): array
    {
        return array_column(self::issues($rows), 'message');
    }

    /**
     * Gli stessi avvisi con lo stato interessato e il modo di risolverli.
     *
     * @param  array<int, StatusRow>  $rows
     * @return list<array{uid: string, code: string, message: string, help: string}>
     */
    public static function issues(array $rows): array
    {
        $active = array_filter($rows, static fn (array $row): bool => (bool) $row['is_active']);
        $byUid = array_column($active, null, 'uid');
        $issues = [];

        $initial = array_find($active, static fn (array $row): bool => (bool) $row['is_initial']);
        $reachable = $initial === null ? [] : self::reachableFrom($initial['uid'], $byUid);

        foreach ($active as $row) {
            $status = ['status' => self::displayLabel($row)];
            $targets = array_filter($row['next'], static fn (string $uid): bool => isset($byUid[$uid]) && $uid !== $row['uid']);

            if ($initial !== null && ! isset($reachable[$row['uid']])) {
                $issues[] = [
                    'uid' => $row['uid'],
                    'code' => 'unreachable',
                    'message' => __(':status non è raggiungibile dallo stato iniziale.', $status),
                    'help' => __('Nessuna nuova anomalia potrà arrivarci: scegli almeno una provenienza in «Ci si arriva da».'),
                ];
            }

            if ($targets === [] && $row['type'] !== StatusType::Closed->value) {
                $issues[] = [
                    'uid' => $row['uid'],
                    'code' => 'no_exit',
                    'message' => __('Da :status non si può passare a nessun altro stato.', $status),
                    'help' => __('Un\'anomalia portata qui resta bloccata: scegli almeno una destinazione in «Da qui si può passare a».'),
                ];
            }

            if ($row['roles'] === []) {
                $issues[] = [
                    'uid' => $row['uid'],
                    'code' => 'no_role',
                    'message' => __('Nessun ruolo può impostare :status.', $status),
                    'help' => __('Nessuno potrà scegliere questo stato: abilita almeno un ruolo.'),
                ];
            }
        }

        return $issues;
    }

    /**
     * @param  StatusRow  $row
     */
    public static function displayLabel(array $row): string
    {
        $name = trim((string) ($row['labels'][Locales::default()] ?? ''));

        return $name !== '' ? $name : ($row['key'] !== '' ? $row['key'] : __('(senza nome)'));
    }

    /**
     * @param  array<int, StatusRow>  $rows
     */
    private static function checkInitial(ValidatorInstance $validator, array $rows, string $prefix): void
    {
        $initial = array_keys(array_filter($rows, static fn (array $row): bool => (bool) $row['is_initial']));

        if ($initial === []) {
            $validator->errors()->add($prefix, __('Scegli lo stato iniziale delle nuove anomalie.'));

            return;
        }

        foreach (array_slice($initial, 1) as $index) {
            $validator->errors()->add("$prefix.$index.is_initial", __('Può esserci un solo stato iniziale.'));
        }

        $row = $rows[$initial[0]];

        if (! $row['is_active']) {
            $validator->errors()->add("$prefix.{$initial[0]}.is_active", __('Lo stato iniziale deve essere attivo.'));
        }

        if ($row['type'] !== StatusType::Open->value) {
            $validator->errors()->add("$prefix.{$initial[0]}.type", __('Lo stato iniziale deve essere di tipo Aperto.'));
        }
    }

    /**
     * @param  array<int, StatusRow>  $rows
     */
    private static function checkClosed(ValidatorInstance $validator, array $rows, string $prefix): void
    {
        $hasClosed = array_any(
            $rows,
            static fn (array $row): bool => $row['is_active'] && $row['type'] === StatusType::Closed->value,
        );

        if (! $hasClosed) {
            $validator->errors()->add($prefix, __('Serve almeno uno stato attivo di tipo Chiuso.'));
        }
    }

    /**
     * @param  array<int, StatusRow>  $rows
     */
    private static function checkUniqueLabels(ValidatorInstance $validator, array $rows, string $prefix): void
    {
        foreach (array_keys(Locales::all()) as $locale) {
            $seen = [];

            foreach ($rows as $index => $row) {
                $name = mb_strtolower(trim((string) ($row['labels'][$locale] ?? '')));

                if ($name === '') {
                    continue;
                }

                if (isset($seen[$name])) {
                    $validator->errors()->add("$prefix.$index.labels.$locale", __('Nome già usato da un altro stato.'));
                }

                $seen[$name] = true;
            }
        }
    }

    /**
     * @param  array<int, StatusRow>  $rows
     */
    private static function checkSelfTransitions(ValidatorInstance $validator, array $rows, string $prefix): void
    {
        foreach ($rows as $index => $row) {
            if (in_array($row['uid'], $row['next'], true)) {
                $validator->errors()->add("$prefix.$index.next", __('Uno stato non può passare a se stesso.'));
            }
        }
    }

    /**
     * @param  array<string, StatusRow>  $byUid
     * @return array<string, true>
     */
    private static function reachableFrom(string $start, array $byUid): array
    {
        $seen = [$start => true];
        $queue = [$start];

        while ($queue !== []) {
            $uid = array_shift($queue);

            foreach ($byUid[$uid]['next'] ?? [] as $next) {
                if (isset($byUid[$next]) && ! isset($seen[$next])) {
                    $seen[$next] = true;
                    $queue[] = $next;
                }
            }
        }

        return $seen;
    }
}
