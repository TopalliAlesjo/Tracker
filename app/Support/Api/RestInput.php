<?php

declare(strict_types=1);

namespace App\Support\Api;

use App\Models\Category;
use App\Models\CustomField;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\Status;
use App\Models\User;
use App\Support\CustomFields\CustomFields;
use App\Support\Fields;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Riferimenti dell'API REST del vecchio tracker ({"id": 3} oppure {"name": "..."})
 * tradotti negli id di Tracker. Un riferimento sconosciuto è un errore 422 sul
 * campo, mai un valore ignorato in silenzio.
 */
final class RestInput
{
    /**
     * Enumerazioni (priorità, gravità…): id numerico, nome inglese del vecchio tracker o etichetta.
     */
    public static function enum(string $field, string $key, mixed $ref): int
    {
        /** @var array<int, string> $labels */
        $labels = Fields::labels($field);
        $names = RestJson::NAMES[$field] ?? [];

        if (is_array($ref) && isset($ref['id']) && is_numeric($ref['id']) && array_key_exists((int) $ref['id'], $labels)) {
            return (int) $ref['id'];
        }
        $name = is_array($ref) ? ($ref['name'] ?? $ref['label'] ?? null) : $ref;
        if (is_string($name)) {
            foreach ([$names, $labels] as $list) {
                $found = array_search(mb_strtolower($name), array_map('mb_strtolower', $list), true);
                if ($found !== false && array_key_exists((int) $found, $labels)) {
                    return (int) $found;
                }
            }
        }

        throw self::invalid($key, __('Valore non valido per «:field». Valori ammessi: :values.', ['field' => $key, 'values' => implode(', ', $labels)]));
    }

    public static function project(User $user, mixed $ref): Project
    {
        $projects = ProjectPermissions::visibleProjectList($user);
        $project = self::byIdOrName($projects, $ref, 'name');

        return $project instanceof Project ? $project : throw self::invalid('project', __('Progetto non trovato.'));
    }

    /** Categoria del progetto (anche quelle comuni ereditate), null se il riferimento è vuoto. */
    public static function category(Project $project, mixed $ref): ?int
    {
        if (self::empty($ref)) {
            return null;
        }
        $category = self::byIdOrName(Category::query()->forProject($project->id)->get(), $ref, 'name');

        return $category instanceof Category ? $category->id : throw self::invalid('category', __('Categoria non trovata nel progetto. Categorie disponibili:').' '
            .Category::query()->forProject($project->id)->orderBy('name')->pluck('name')->unique()->implode(', ').'.');
    }

    public static function version(Project $project, mixed $ref, string $key): ?int
    {
        if (self::empty($ref)) {
            return null;
        }
        $version = self::byIdOrName(ProjectVersion::query()->where('project_id', $project->id)->get(), $ref, 'name');

        $names = ProjectVersion::query()->where('project_id', $project->id)->orderBy('name')->pluck('name')->implode(', ');

        return $version instanceof ProjectVersion ? $version->id : throw self::invalid($key, __('Versione non trovata nel progetto.').' '.($names !== '' ? __('Versioni disponibili: :names.', ['names' => $names]) : __('Il progetto non ha versioni.')));
    }

    /** Utente per id o nome utente; null per {"id": 0} o vuoto (nessuno). */
    public static function user(mixed $ref, string $key): ?int
    {
        if (self::empty($ref)) {
            return null;
        }
        $id = is_array($ref) && isset($ref['id']) && is_numeric($ref['id']) ? (int) $ref['id'] : null;
        $name = is_array($ref) ? ($ref['name'] ?? null) : $ref;
        $user = $id !== null
            ? User::query()->whereKey($id)->first()
            : (is_string($name) ? User::query()->where('username', $name)->first() : null);

        return $user instanceof User ? $user->id : throw self::invalid($key, __('Utente non trovato.'));
    }

    /** Stato per id, chiave («assigned») o etichetta. */
    public static function status(mixed $ref): Status
    {
        $statuses = Status::query()->where('is_active', true)->get();
        if (is_array($ref) && isset($ref['id']) && is_numeric($ref['id'])) {
            $found = $statuses->firstWhere('id', (int) $ref['id']);
        } else {
            $name = mb_strtolower((string) (is_array($ref) ? ($ref['name'] ?? $ref['label'] ?? '') : $ref));
            $found = $statuses->first(fn (Status $s): bool => mb_strtolower($s->key) === $name || mb_strtolower($s->label()) === $name);
        }

        return $found instanceof Status ? $found : throw self::invalid('status', __('Stato non trovato. Stati disponibili (chiave):').' '.$statuses->sortBy('position')->pluck('key')->implode(', ').'.');
    }

    /** {"name": "private"} / {"id": 50} → true. */
    public static function isPrivate(mixed $ref): bool
    {
        $name = is_array($ref) ? ($ref['name'] ?? null) : $ref;

        return $name === 'private' || (is_array($ref) && (int) ($ref['id'] ?? 10) === 50);
    }

    /**
     * [{"field": {"id"|"name"}, "value": "..."}] → custom_field_{id} => valore,
     * come li riceve CustomFields::validate. Le liste multiple si scrivono «a|b».
     *
     * @return array<string, mixed>
     */
    public static function customFields(Project $project, mixed $list): array
    {
        if (! is_array($list)) {
            return [];
        }
        $fields = CustomFields::forProject($project);
        $input = [];
        foreach ($list as $i => $item) {
            $field = is_array($item) ? self::byIdOrName($fields, $item['field'] ?? null, 'name') : null;
            if (! $field instanceof CustomField) {
                throw self::invalid("custom_fields.$i", __('Campo personalizzato non trovato nel progetto.'));
            }
            $input[CustomFields::inputName($field)] = $item['value'] ?? null;
        }

        return $input;
    }

    /** @param  Collection<int, covariant \Illuminate\Database\Eloquent\Model>  $models */
    private static function byIdOrName(Collection $models, mixed $ref, string $nameColumn): mixed
    {
        if (is_array($ref) && isset($ref['id']) && is_numeric($ref['id'])) {
            return $models->first(fn ($m): bool => (int) $m->getKey() === (int) $ref['id']);
        }
        $name = is_array($ref) ? ($ref['name'] ?? null) : $ref;
        if (! is_string($name) || $name === '') {
            return null;
        }

        return $models->first(fn ($m): bool => mb_strtolower((string) $m->getAttribute($nameColumn)) === mb_strtolower($name));
    }

    private static function empty(mixed $ref): bool
    {
        return $ref === null || $ref === '' || $ref === [] || (is_array($ref) && array_key_exists('id', $ref) && (int) $ref['id'] === 0 && ! isset($ref['name']));
    }

    private static function invalid(string $key, ?string $message = null): ValidationException
    {
        return ValidationException::withMessages([$key => $message ?? __('Valore non valido per «:field».', ['field' => $key])]);
    }
}
