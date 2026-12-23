<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Project;
use App\Support\Audit;
use App\Support\CustomFields\CustomFields;
use App\Support\CustomFields\ValueConversion;
use App\Support\Projects\ProjectPermissions;
use App\Support\Roles;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * manage_custom_field_page.php e manage_custom_field_edit_page.php: elenco
 * oppure modulo dei campi personalizzati, con i progetti collegati.
 */
#[Layout('layouts.app')]
#[Title('Campi personalizzati')]
final class CustomFieldManager extends Component
{
    /** Tipi nell'ordine della scelta: icona, nome semplice, esempio. */
    public const TYPE_HELP = [
        'string' => ['fa-font', 'Testo breve', 'Una riga: «Rossi S.p.A.»'],
        'textarea' => ['fa-align-left', 'Testo lungo', 'Più righe, per spiegazioni'],
        'enum' => ['fa-caret-square-o-down', 'Menu a tendina', 'Una scelta: Test, Produzione'],
        'radio' => ['fa-dot-circle-o', 'Scelta tra pulsanti', 'Una scelta, tutte in vista'],
        'list' => ['fa-list', 'Elenco', 'Una scelta da un riquadro'],
        'checkbox' => ['fa-check-square-o', 'Caselle di spunta', 'Più scelte, tutte in vista'],
        'multilist' => ['fa-list-ul', 'Elenco a scelta multipla', 'Più scelte da un riquadro'],
        'numeric' => ['fa-hashtag', 'Numero intero', '42'],
        'float' => ['fa-percent', 'Numero con decimali', '19,90'],
        'date' => ['fa-calendar', 'Data', 'Un giorno dal calendario'],
        'email' => ['fa-envelope-o', 'Email', 'nome@azienda.it'],
    ];

    /** Momenti in cui il campo può comparire. */
    public const MOMENTS = [
        'report' => ['Segnalazione', 'quando si apre l\'anomalia'],
        'update' => ['Modifica', 'quando si modifica l\'anomalia'],
        'resolved' => ['Risoluzione', 'quando passa a uno stato risolto'],
        'closed' => ['Chiusura', 'quando passa a uno stato chiuso'],
    ];

    /** Modulo aperto: '' = elenco, «nuovo» o l'id del campo. */
    #[Url(as: 'id', history: true, except: '')]
    public string $open = '';

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public bool $showForm = false;

    public string $name = '';

    public string $type = 'string';

    /** Uno per riga; nel database restano «a|b|c» come nel vecchio tracker. */
    public string $possibleValues = '';

    public string $defaultValue = '';

    /** @var list<string> valori predefiniti dei tipi a scelta multipla */
    public array $defaultChoices = [];

    public string $validRegexp = '';

    public int|string $lengthMin = 0;

    public int|string $lengthMax = 0;

    public string $readRole = 'viewer';

    public string $writeRole = 'reporter';

    /** @var array<string, bool> display_report … require_closed */
    public array $flags = [];

    /** @var list<string> */
    public array $projectIds = [];

    /** @var array{count: int, examples: list<string>}|null valori salvati che la modifica renderebbe non validi */
    #[Locked]
    public ?array $impact = null;

    public function mount(): void
    {
        $this->authorize('custom_fields.manage');
        $this->flags = self::defaultFlags();
        $this->openFromUrl();
    }

    /** Indietro e avanti del browser. */
    public function updatedOpen(): void
    {
        $this->authorize('custom_fields.manage');
        $this->openFromUrl();
    }

    public function create(): void
    {
        $this->authorize('custom_fields.manage');
        $this->cancel();
        $this->showForm = true;
        $this->open = 'nuovo';
        // Con un solo progetto la scelta è ovvia.
        $projects = Project::query()->where('is_active', true)->limit(2)->pluck('id');
        $this->projectIds = $projects->count() === 1 ? [(string) $projects->first()] : [];
    }

    public function edit(int $fieldId): void
    {
        $this->authorize('custom_fields.manage');
        $field = CustomField::query()->with('projects')->findOrFail($fieldId);
        $this->cancel();
        $this->editingId = $field->id;
        $this->open = (string) $field->id;
        $this->showForm = true;
        $this->name = $field->name;
        $this->type = $field->type;
        $this->possibleValues = implode("\n", $field->options());
        $this->defaultValue = (string) $field->default_value;
        $this->defaultChoices = in_array($field->type, CustomFields::MULTI, true) ? CustomFields::selected($field->default_value) : [];
        $this->validRegexp = (string) $field->valid_regexp;
        $this->lengthMin = $field->length_min;
        $this->lengthMax = $field->length_max;
        $this->readRole = $field->read_role;
        $this->writeRole = $field->write_role;
        foreach (array_keys(self::defaultFlags()) as $flag) {
            $this->flags[$flag] = (bool) $field->getAttribute($flag);
        }
        $this->projectIds = array_values(array_map(strval(...), $field->projects->pluck('id')->all()));
    }

    public function cancel(): void
    {
        $this->resetValidation();
        $this->reset('open', 'editingId', 'showForm', 'name', 'type', 'possibleValues', 'defaultValue', 'defaultChoices', 'validRegexp', 'lengthMin', 'lengthMax', 'readRole', 'writeRole', 'projectIds', 'impact');
        $this->flags = self::defaultFlags();
    }

    /** Un valore predefinito, una lunghezza o un formato del tipo precedente non hanno senso nel nuovo. */
    public function updatedType(): void
    {
        $this->resetValidation();
        $this->defaultValue = '';
        $this->defaultChoices = [];
        if (! $this->hasFormat()) {
            $this->validRegexp = '';
            $this->lengthMin = $this->lengthMax = 0;
        }
        $this->impact = null;
    }

    public function updatedPossibleValues(): void
    {
        $options = $this->options();
        $this->possibleValues = implode("\n", $options);
        $this->defaultChoices = array_values(array_intersect($this->defaultChoices, $options));
        if (in_array($this->type, CustomFields::WITH_OPTIONS, true) && ! in_array($this->defaultValue, $options, true)) {
            $this->defaultValue = '';
        }
        $this->impact = null;
    }

    /** Obbligatorio implica visibile: un campo che non si vede non si può compilare. */
    public function updatedFlags(mixed $value, ?string $key = null): void
    {
        if ($key !== null && str_starts_with($key, 'require_') && $value) {
            $this->flags['display_'.substr($key, 8)] = true;
        } elseif ($key !== null && str_starts_with($key, 'display_') && ! $value) {
            $this->flags['require_'.substr($key, 8)] = false;
        }
    }

    /**
     * @param  bool  $force  salva anche se i valori segnalati in $impact non andranno più bene
     */
    public function save(bool $force = false): void
    {
        $this->authorize('custom_fields.manage');
        $acknowledged = $force ? ($this->impact['count'] ?? 0) : 0;
        $this->impact = null;
        $this->name = trim($this->name);
        $this->validRegexp = trim($this->validRegexp);
        $this->lengthMin = $this->lengthMin === '' ? 0 : $this->lengthMin;
        $this->lengthMax = $this->lengthMax === '' ? 0 : $this->lengthMax;
        $multi = in_array($this->type, CustomFields::MULTI, true);
        $this->defaultValue = $multi ? implode('|', $this->defaultChoices) : trim($this->defaultValue);
        $options = $this->options();
        $this->possibleValues = implode("\n", $options);
        $withOptions = in_array($this->type, CustomFields::WITH_OPTIONS, true);

        $this->validate([
            'name' => ['required', 'string', 'max:64', Rule::unique('custom_fields', 'name')->ignore($this->editingId)],
            'type' => ['required', Rule::in(array_keys(CustomFields::TYPES))],
            'possibleValues' => [Rule::requiredIf($withOptions), 'nullable', 'string', 'max:4000'],
            'defaultValue' => ['nullable', 'string', 'max:255'],
            'validRegexp' => ['nullable', 'string', 'max:255'],
            'lengthMin' => ['integer', 'min:0', 'max:65535'],
            'lengthMax' => ['integer', 'min:0', 'max:65535'],
            'readRole' => ['required', Rule::in(Roles::keys())],
            'writeRole' => ['required', Rule::in(Roles::keys())],
            'projectIds' => ['array'],
            'projectIds.*' => ['integer', Rule::exists('projects', 'id')],
        ], [
            'possibleValues.required' => __('Scrivi almeno un valore tra cui scegliere.'),
            'name.unique' => __('Esiste già un campo con questo nome.'),
        ], [
            'name' => __('nome'), 'type' => __('tipo'), 'possibleValues' => __('valori possibili'), 'defaultValue' => __('valore predefinito'),
            'validRegexp' => __('espressione regolare'), 'lengthMin' => __('lunghezza minima'), 'lengthMax' => __('lunghezza massima'),
        ]);

        if ($this->validRegexp !== '' && CustomFields::matches($this->validRegexp, '') === null) {
            $this->addError('validRegexp', __('L\'espressione regolare non è valida.'));

            return;
        }
        if ((int) $this->lengthMax > 0 && (int) $this->lengthMin > (int) $this->lengthMax) {
            $this->addError('lengthMin', __('La lunghezza minima supera la massima.'));

            return;
        }
        // Il campo deve poter essere letto da chi lo scrive.
        if (Roles::level($this->writeRole) < Roles::level($this->readRole)) {
            $this->addError('writeRole', __('Chi può scrivere il campo deve anche poterlo leggere.'));

            return;
        }

        $field = $this->editingId === null ? new CustomField : CustomField::query()->findOrFail($this->editingId);
        $before = clone $field;
        $format = $this->hasFormat();
        $flags = array_intersect_key(array_map('boolval', $this->flags), self::defaultFlags());
        foreach (CustomFields::CONTEXTS as $context) {
            $flags['display_'.$context] = $flags['display_'.$context] || $flags['require_'.$context];
        }
        $field->fill([
            'name' => $this->name, 'type' => $this->type,
            'possible_values' => $this->storedOptions($before, $options, $withOptions),
            'default_value' => $this->defaultValue !== '' ? $this->defaultValue : null,
            // Lunghezza e formato valgono solo per ciò che si scrive a mano: su un elenco escluderebbero valori ammessi.
            'valid_regexp' => $format && $this->validRegexp !== '' ? $this->validRegexp : null,
            'length_min' => $format ? (int) $this->lengthMin : 0, 'length_max' => $format ? (int) $this->lengthMax : 0,
            'read_role' => $this->readRole, 'write_role' => $this->writeRole,
        ] + $flags);

        if ($this->defaultValue !== '' && $field->isDirty(['type', 'possible_values', 'default_value', 'valid_regexp', 'length_min', 'length_max'])) {
            try {
                CustomFields::normalize($field, $this->defaultValue);
            } catch (\InvalidArgumentException) {
                $this->addError('defaultValue', __('Il valore predefinito non è valido per questo campo.'));

                return;
            }
        }

        $conversion = $field->exists ? ValueConversion::plan($before, $field) : null;
        if ($conversion !== null && $conversion->invalid > 0 && $conversion->invalid !== $acknowledged) {
            $this->impact = ['count' => $conversion->invalid, 'examples' => $conversion->examples];

            return;
        }

        DB::transaction(function () use ($field, $conversion): void {
            $field->save();
            foreach ($conversion->converted ?? [] as $id => $value) {
                CustomFieldValue::query()->whereKey($id)->update(['value' => $value]);
            }
            $keep = $field->projects()->pluck('projects.id')->map(fn ($id): int => (int) $id)->all();
            $wanted = array_map('intval', $this->projectIds);
            $field->projects()->detach(array_diff($keep, $wanted));
            $field->projects()->attach(array_fill_keys(array_values(array_diff($wanted, $keep)), ['sequence' => 0]));
        });
        ProjectPermissions::flush();

        $created = $field->wasRecentlyCreated;
        Audit::log($created ? 'custom_field.created' : 'custom_field.updated', $field, ['nome' => $field->name, 'tipo' => $field->type]);
        $this->cancel();
        session()->now('custom-field-status', $created ? __('Campo «:name» creato.', ['name' => $field->name]) : __('Campo «:name» salvato.', ['name' => $field->name]));
    }

    public function delete(): void
    {
        $this->authorize('custom_fields.manage');
        $field = CustomField::query()->findOrFail((int) $this->editingId);
        Audit::log('custom_field.deleted', $field, ['nome' => $field->name, 'valori' => $field->values()->count()]);
        $field->delete();
        ProjectPermissions::flush();
        $this->cancel();
        session()->now('custom-field-status', __('Campo «:name» eliminato.', ['name' => $field->name]));
    }

    public function render(): View
    {
        $this->authorize('custom_fields.manage');

        if (! $this->showForm) {
            return view('livewire.admin.custom-field-manager', [
                'fields' => CustomField::query()->with('projects:id,name')->withCount('values')->orderBy('name')->get(),
            ]);
        }

        $options = $this->options();

        return view('livewire.admin.custom-field-manager', [
            'projects' => Project::query()->orderByDesc('is_active')->orderBy('name')->get(['id', 'name', 'is_active']),
            'roles' => Roles::ordered(),
            'options' => $options,
            'withOptions' => in_array($this->type, CustomFields::WITH_OPTIONS, true),
            'multi' => in_array($this->type, CustomFields::MULTI, true),
            'hasFormat' => $this->hasFormat(),
            'dynamic' => str_starts_with($options[0] ?? '', '='),
            'valueCount' => $this->editingId !== null ? CustomFieldValue::query()->where('custom_field_id', $this->editingId)->count() : 0,
            'preview' => new CustomField([
                'name' => $this->name !== '' ? $this->name : __('Nome del campo'), 'type' => $this->type, 'possible_values' => implode('|', $options),
                'default_value' => in_array($this->type, CustomFields::MULTI, true) ? implode('|', $this->defaultChoices) : $this->defaultValue,
                'require_report' => (bool) ($this->flags['require_report'] ?? false),
            ]),
        ]);
    }

    /**
     * Riassunto per l'elenco: «Obbligatorio in segnalazione · visibile in modifica».
     */
    public static function whenSummary(CustomField $field): string
    {
        $required = $visible = [];
        foreach (self::MOMENTS as $context => [$label]) {
            if (! $field->getAttribute('display_'.$context)) {
                continue;
            }
            if (CustomFields::required($field, $context)) {
                $required[] = mb_strtolower(__($label));
            } else {
                $visible[] = mb_strtolower(__($label));
            }
        }
        /** @var list<string> $parts */
        $parts = array_filter([
            $required !== [] ? __('Obbligatorio in :when', ['when' => implode(', ', $required)]) : null,
            $visible !== [] ? ($required !== [] ? __('facoltativo in :when', ['when' => implode(', ', $visible)]) : __('Facoltativo in :when', ['when' => implode(', ', $visible)])) : null,
        ]);

        return $parts !== [] ? implode(' · ', $parts) : __('Non viene mai chiesto');
    }

    private function openFromUrl(): void
    {
        if ($this->open === 'nuovo') {
            $this->create();
        } elseif (ctype_digit($this->open) && CustomField::query()->whereKey((int) $this->open)->exists()) {
            $this->edit((int) $this->open);
        } else {
            $this->cancel();
        }
    }

    /** Lunghezza ed espressione regolare hanno senso solo per i testi e i numeri scritti a mano. */
    private function hasFormat(): bool
    {
        return in_array($this->type, ['string', 'textarea', 'numeric', 'float', 'email'], true);
    }

    /**
     * @return list<string>
     */
    private function options(): array
    {
        $lines = array_map('trim', preg_split('/\R|\|/u', $this->possibleValues) ?: []);

        return array_values(array_unique(array_filter($lines, fn (string $line): bool => $line !== '')));
    }

    /**
     * Se l'elenco non è cambiato resta il testo originale: il vecchio tracker ammette
     * forme particolari (valori vuoti, «=versions») che qui non si vedono.
     *
     * @param  list<string>  $options
     */
    private function storedOptions(CustomField $before, array $options, bool $withOptions): ?string
    {
        if (! $withOptions || $options === $before->options()) {
            return $before->possible_values;
        }

        return implode('|', $options);
    }

    /**
     * @return array<string, bool>
     */
    private static function defaultFlags(): array
    {
        return [
            'display_report' => true, 'display_update' => true, 'display_resolved' => false, 'display_closed' => false,
            'require_report' => false, 'require_update' => false, 'require_resolved' => false, 'require_closed' => false,
        ];
    }
}
