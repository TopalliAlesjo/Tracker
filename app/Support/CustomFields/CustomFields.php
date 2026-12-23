<?php

declare(strict_types=1);

namespace App\Support\CustomFields;

use App\Enums\StatusType;
use App\Models\CustomField;
use App\Models\Project;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\TicketHistory;
use App\Models\User;
use App\Support\Projects\AccessCache;
use App\Support\Projects\ProjectPermissions;
use App\Support\Roles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Regole dei campi personalizzati (core/custom_field_api.php del vecchio tracker):
 * tipi, chi li legge e li scrive, dove compaiono, validazione e formato.
 *
 * Contesti: report (segnalazione), update (modifica), resolved e closed
 * (cambio di stato verso uno stato risolto o chiuso).
 */
final class CustomFields
{
    /** Tipi con l'etichetta del vecchio tracker. */
    public const TYPES = [
        'string' => 'Testo breve',
        'textarea' => 'Testo lungo',
        'numeric' => 'Numero intero',
        'float' => 'Numero con decimali',
        'email' => 'Email',
        'date' => 'Data',
        'enum' => 'Menu a tendina',
        'list' => 'Elenco',
        'multilist' => 'Elenco a scelta multipla',
        'checkbox' => 'Caselle di spunta',
        'radio' => 'Scelta tra pulsanti',
    ];

    /** Tipi con più valori, salvati come «|a|b|». */
    public const MULTI = ['checkbox', 'multilist'];

    /** Tipi che scelgono tra i valori possibili. */
    public const WITH_OPTIONS = ['enum', 'list', 'multilist', 'checkbox', 'radio'];

    public const CONTEXTS = ['report', 'update', 'resolved', 'closed'];

    /**
     * Campi collegati al progetto, in ordine (letti una volta per richiesta).
     *
     * @return Collection<int, CustomField>
     */
    public static function forProject(Project $project): Collection
    {
        /** @var Collection<int, CustomField> */
        return app(AccessCache::class)->remember('custom_fields.project.'.$project->id, fn (): Collection => $project->customFields()->get());
    }

    /**
     * Tutti i campi, per le colonne e la cronologia.
     *
     * @return Collection<int, CustomField>
     */
    public static function all(): Collection
    {
        /** @var Collection<int, CustomField> */
        return app(AccessCache::class)->remember('custom_fields.all', fn (): Collection => CustomField::query()->orderBy('name')->get()->keyBy('id'));
    }

    public static function canRead(User $user, Project $project, CustomField $field): bool
    {
        return Roles::level(ProjectPermissions::roleIn($user, $project)) >= Roles::level($field->read_role);
    }

    public static function canWrite(User $user, Project $project, CustomField $field): bool
    {
        return Roles::level(ProjectPermissions::roleIn($user, $project)) >= Roles::level($field->write_role)
            && self::canRead($user, $project, $field);
    }

    /**
     * @return Collection<int, CustomField>
     */
    public static function readable(User $user, Project $project): Collection
    {
        return self::forProject($project)->filter(fn (CustomField $f): bool => self::canRead($user, $project, $f))->values();
    }

    /**
     * Cronologia senza le modifiche ai campi personalizzati che l'utente non può leggere.
     *
     * @param  Builder<TicketHistory>|HasMany<TicketHistory, Ticket>  $history
     */
    public static function hideUnreadable(Builder|HasMany $history, User $user, Project $project): void
    {
        $readable = self::readable($user, $project)->map(fn (CustomField $f): string => 'cf:'.$f->id)->all();
        $history->where(fn ($q) => $q->where('field', 'not like', 'cf:%')->orWhereIn('field', $readable));
    }

    /**
     * Campi da compilare in un contesto: mostrati lì e scrivibili dall'utente.
     *
     * @return Collection<int, CustomField>
     */
    public static function editable(User $user, Project $project, string $context): Collection
    {
        return self::forProject($project)
            ->filter(fn (CustomField $f): bool => (bool) $f->getAttribute('display_'.$context) && self::canWrite($user, $project, $f))
            ->values();
    }

    /** Contesto dei campi da chiedere passando a uno stato risolto o chiuso. */
    public static function statusContext(Status $status): ?string
    {
        return match ($status->type) {
            StatusType::Resolved => 'resolved',
            StatusType::Closed => 'closed',
            default => null,
        };
    }

    public static function required(CustomField $field, string $context): bool
    {
        return (bool) $field->getAttribute('require_'.$context);
    }

    /**
     * Valori salvati dell'anomalia, per campo.
     *
     * @return array<int, string>
     */
    public static function values(Ticket $ticket): array
    {
        return $ticket->customValues->mapWithKeys(fn ($v): array => [(int) $v->custom_field_id => (string) $v->value])->all();
    }

    public static function inputName(CustomField $field): string
    {
        return 'custom_field_'.$field->id;
    }

    /**
     * Controlla e converte i valori inviati. Un campo assente dalla richiesta
     * resta com'è (salvo che sia obbligatorio e vuoto).
     *
     * @param  Collection<int, CustomField>  $fields
     * @param  array<string, mixed>  $input  custom_field_{id} => valore
     * @param  array<int, string>  $current  valori già salvati
     * @return array<int, string|null> id del campo => valore da salvare (null = vuoto)
     */
    public static function validate(Collection $fields, array $input, string $context, array $current = []): array
    {
        $values = [];
        $errors = [];

        foreach ($fields as $field) {
            $key = self::inputName($field);
            if (! array_key_exists($key, $input)) {
                if (self::required($field, $context) && ($current[$field->id] ?? '') === '') {
                    $errors[$key] = __('Il campo obbligatorio «:field» è vuoto.', ['field' => $field->name]);
                }

                continue;
            }

            try {
                $value = self::normalize($field, $input[$key]);
            } catch (\InvalidArgumentException $e) {
                $errors[$key] = $e->getMessage();

                continue;
            }

            if ($value === null && self::required($field, $context)) {
                $errors[$key] = __('Il campo obbligatorio «:field» è vuoto.', ['field' => $field->name]);

                continue;
            }

            $values[$field->id] = $value;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $values;
    }

    /**
     * Valore inviato → valore da salvare. Lancia InvalidArgumentException con il
     * messaggio per l'utente se il valore non va bene.
     */
    public static function normalize(CustomField $field, mixed $raw): ?string
    {
        $invalid = fn (): \InvalidArgumentException => new \InvalidArgumentException(__('Valore non valido per il campo «:field».', ['field' => $field->name]));

        if (in_array($field->type, self::MULTI, true)) {
            $items = is_array($raw) ? $raw : ($raw === null || $raw === '' ? [] : explode('|', (string) $raw));
            $items = array_values(array_unique(array_filter(array_map(fn ($v): string => trim(is_scalar($v) ? (string) $v : ''), $items), fn (string $v): bool => $v !== '')));
            if (array_diff($items, $field->options()) !== []) {
                throw $invalid();
            }
            // Nell'ordine dei valori possibili, come il vecchio tracker.
            $items = array_values(array_intersect($field->options(), $items));

            return $items === [] ? null : '|'.implode('|', $items).'|';
        }

        if (is_array($raw) || (! is_scalar($raw) && $raw !== null)) {
            throw $invalid();
        }
        $value = trim(str_replace(["\r\n", "\r"], "\n", (string) $raw));
        if ($value === '') {
            return null;
        }

        switch ($field->type) {
            case 'numeric':
                if (preg_match('/^-?\d+$/', $value) !== 1) {
                    throw $invalid();
                }
                break;
            case 'float':
                $value = str_replace(',', '.', $value);
                if (! is_numeric($value)) {
                    throw $invalid();
                }
                break;
            case 'email':
                if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                    throw $invalid();
                }
                break;
            case 'date':
                if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                    throw $invalid();
                }
                break;
            case 'enum':
            case 'list':
            case 'radio':
                if (! in_array($value, $field->options(), true)) {
                    throw $invalid();
                }
                break;
        }

        $length = mb_strlen($value);
        if (($field->length_min > 0 && $length < $field->length_min) || ($field->length_max > 0 && $length > $field->length_max)
            || $length > 65535) {
            throw new \InvalidArgumentException(__('Il campo «:field» deve essere lungo tra :min e :max caratteri.', [
                'field' => $field->name, 'min' => $field->length_min, 'max' => $field->length_max > 0 ? $field->length_max : 65535,
            ]));
        }

        // Un'espressione non valida (importata dal vecchio tracker) non deve impedire di salvare le anomalie.
        if (filled($field->valid_regexp) && self::matches((string) $field->valid_regexp, $value) === false) {
            throw $invalid();
        }

        return $value;
    }

    /**
     * Espressione regolare dell'amministratore (senza delimitatori, come nel vecchio tracker).
     * null se l'espressione non è valida.
     */
    public static function matches(string $pattern, string $value): ?bool
    {
        // Delimitatore che non si può scrivere in un modulo: «/» e «\/» restano com'erano.
        $result = @preg_match("\x01".str_replace("\x01", '', $pattern)."\x01u", $value);

        return $result === false ? null : $result === 1;
    }

    /**
     * Valori scelti di un campo a più valori.
     *
     * @return list<string>
     */
    public static function selected(?string $value): array
    {
        return array_values(array_filter(explode('|', (string) $value), fn (string $v): bool => $v !== ''));
    }

    /** Valore da mostrare (pagine, cronologia, esportazione). */
    public static function display(CustomField $field, ?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return in_array($field->type, self::MULTI, true) ? implode(', ', self::selected($value)) : $value;
    }

    /**
     * Valore della colonna «custom_nome» per un'anomalia, vuoto se il campo non
     * è collegato al progetto o l'utente non può leggerlo.
     */
    public static function cell(?User $viewer, Ticket $ticket, string $column): string
    {
        $field = self::all()->first(fn (CustomField $f): bool => self::column($f) === $column);
        if ($viewer === null || $field === null || ! self::forProject($ticket->project)->contains('id', $field->id)
            || ! self::canRead($viewer, $ticket->project, $field)) {
            return '';
        }

        return self::display($field, self::values($ticket)[$field->id] ?? null);
    }

    /** Nome del campo per la colonna «custom_nome» (columns_api.php). */
    public static function column(CustomField $field): string
    {
        return 'custom_'.$field->name;
    }
}
