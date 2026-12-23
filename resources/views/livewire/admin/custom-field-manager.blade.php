{{-- manage_custom_field_page.php + manage_custom_field_edit_page.php: elenco oppure modulo. --}}
@php
    use App\Livewire\Admin\CustomFieldManager;
    use App\Support\Roles;
    $title = ! $showForm ? __('Campi personalizzati') : ($editingId === null ? __('Nuovo campo personalizzato') : __('Modifica campo personalizzato'));
@endphp
<x-admin.page active="custom_fields" :title="$title" :description="$showForm ? __('Scegli che informazione raccogliere, quando chiederla e in quali progetti.') : __('Informazioni in più da raccogliere nelle anomalie, per esempio «Ambiente» o «Numero ordine». Ogni campo compare solo nei progetti che scegli.')" :back="$showForm ? [route('admin.custom-fields'), __('Torna ai campi')] : null">
@unless ($showForm)
	<x-slot:actions><button type="button" class="btn btn-primary" wire:click="create"><i class="fa fa-plus" aria-hidden="true"></i>{{ __('Nuovo campo') }}</button></x-slot:actions>
@endunless
@if (session('custom-field-status'))
	<div class="alert alert-success" role="status" x-data x-init="window.scrollTo({ top: 0 })">{{ session('custom-field-status') }}</div>
@endif

@if (! $showForm)
@if ($fields->isEmpty())
	<x-admin.card flush>
		<x-admin.empty icon="fa-list-ul" :title="__('Ancora nessun campo personalizzato')">{{ __('Se riassunto, descrizione e categoria non bastano, aggiungi un campo: per esempio un menu «Ambiente» con Test e Produzione, da compilare quando si segnala.') }}
			<x-slot:actions><button type="button" class="btn btn-primary" wire:click="create">{{ __('Crea il primo campo') }}</button></x-slot:actions>
		</x-admin.empty>
	</x-admin.card>
@else
	<x-admin.card flush>
		<div class="adm-table-wrap">
		<table class="adm-table">
			<thead><tr><th scope="col">{{ __('Campo') }}</th><th scope="col">{{ __('Quando si compila') }}</th><th scope="col">{{ __('Progetti') }}</th><th scope="col">{{ __('Compilato in') }}</th><th scope="col"><span class="sr-only">{{ __('Azioni') }}</span></th></tr></thead>
			<tbody>
@foreach ($fields as $field)
				<tr wire:key="field-{{ $field->id }}">
					<td><a class="adm-main" href="{{ route('admin.custom-fields', ['id' => $field->id]) }}" wire:click.prevent="edit({{ $field->id }})">{{ $field->name }}</a><span class="adm-sub">{{ __(CustomFieldManager::TYPE_HELP[$field->type][1] ?? $field->type) }}@if (in_array($field->type, \App\Support\CustomFields\CustomFields::WITH_OPTIONS, true)): {{ \Illuminate\Support\Str::limit(implode(', ', $field->options()), 60) }}@endif</span></td>
					<td>{{ CustomFieldManager::whenSummary($field) }}</td>
					<td>@if ($field->projects->isEmpty())<span class="adm-badge is-warn">{{ __('Nessun progetto') }}</span>@elseif ($field->projects->count() === 1){{ $field->projects->first()->name }}@else<span title="{{ $field->projects->pluck('name')->implode(', ') }}">{{ __(':projects progetti', ['projects' => $field->projects->count()]) }}</span>@endif</td>
					<td>{{ trans_choice(':count anomalia|:count anomalie', $field->values_count) }}</td>
					<td><div class="adm-actions"><button type="button" class="btn btn-white btn-sm" wire:click="edit({{ $field->id }})" aria-label="{{ __('Modifica :field', ['field' => $field->name]) }}">{{ __('Modifica') }}</button></div></td>
				</tr>
@endforeach
			</tbody>
		</table>
		</div>
	</x-admin.card>
@endif
@else
{{-- novalidate: i campi dell'anteprima, vuoti e obbligatori, bloccherebbero l'invio senza dire nulla. --}}
	<form id="manage-custom-field-form" class="adm-stack" novalidate wire:submit="save" wire:key="field-form-{{ $editingId ?? 'nuovo' }}">
@if ($impact !== null)
		<div class="alert alert-warning" role="alert" x-data x-init="$el.scrollIntoView({ block: 'center' })">
			<p><strong>{{ $impact['count'] === 1 ? __('In 1 anomalia il valore già salvato non va più bene') : __('In :count anomalie il valore già salvato non va più bene', ['count' => $impact['count']]) }}</strong> {{ __('con questa modifica (per esempio :impact).', ['impact' => implode(', ', array_map(fn ($v) => '«'.\Illuminate\Support\Str::limit($v, 40).'»', $impact['examples']))]) }}</p>
			<p>{{ __('Se salvi, i valori restano dove sono, ma chi modificherà quelle anomalie dovrà sceglierne uno nuovo.') }}</p>
			<div class="adm-actions sys-alert-actions"><button type="button" class="btn btn-white" wire:click="save(true)">{{ __('Salva comunque') }}</button></div>
		</div>
@endif
		<div class="sys-form-split">
		<div class="adm-stack">
		<x-admin.card :title="__('Che informazione serve')">
			<div class="adm-form">
				<x-admin.field :label="__('Nome')" for="cf-name" required error="name" :hint="__('È la domanda che leggerà chi compila, per esempio «Ambiente».')" wide>
					<input id="cf-name" type="text" maxlength="64" wire:model.live.blur="name" required>
				</x-admin.field>
				<x-admin.field :label="__('Tipo')" error="type" wide>
					<div class="adm-choices sys-types">
@foreach (CustomFieldManager::TYPE_HELP as $key => [$icon, $label, $example])
						<label class="adm-choice" wire:key="type-{{ $key }}"><input type="radio" name="cf-type" value="{{ $key }}" wire:model.live="type"><span><strong><i class="fa {{ $icon }}" aria-hidden="true"></i> {{ __($label) }}</strong><small>{{ __($example) }}</small></span></label>
@endforeach
					</div>
				</x-admin.field>
@if ($withOptions)
				<x-admin.field :label="__('Valori tra cui scegliere')" for="cf-values" required error="possibleValues" :hint="__('Uno per riga, nell\'ordine in cui li vuoi mostrare.')" wire:key="cf-options">
					<textarea id="cf-values" rows="5" maxlength="4000" wire:model.live.blur="possibleValues" placeholder="{{ __('Test') }}&#10;{{ __('Produzione') }}"></textarea>
@if ($dynamic)
					<p class="adm-hint">{{ __('«:options» è un elenco automatico del vecchio tracker che Tracker non calcola: sostituiscilo con i valori veri.', ['options' => $options[0]]) }}</p>
@endif
				</x-admin.field>
@endif
				<x-admin.field :label="__('Valore già inserito')" :for="$multi ? null : 'cf-default'" error="defaultValue" :hint="__('Facoltativo: chi segnala lo trova già compilato e può cambiarlo.')" wire:key="cf-default-{{ $type }}">
@if ($multi)
					<div class="adm-chips">
@forelse ($options as $option)
						<label class="adm-chip" wire:key="default-{{ md5($option) }}"><input type="checkbox" value="{{ $option }}" wire:model.live="defaultChoices">{{ $option }}</label>
@empty
						<span class="adm-hint">{{ __('Scrivi prima i valori.') }}</span>
@endforelse
					</div>
@elseif ($withOptions)
					<select id="cf-default" wire:model.live="defaultValue" data-ui-search="false"><option value="">{{ __('Nessuno') }}</option>@foreach ($options as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach</select>
@elseif ($type === 'textarea')
					<textarea id="cf-default" rows="3" maxlength="255" wire:model.live.blur="defaultValue"></textarea>
@else
					<input id="cf-default" type="{{ $type === 'date' ? 'date' : 'text' }}" @if (in_array($type, ['numeric', 'float'], true)) inputmode="decimal" @endif maxlength="255" wire:model.live.blur="defaultValue">
@endif
				</x-admin.field>
			</div>
		</x-admin.card>

		<x-admin.card :title="__('Quando compare')" :description="__('Un campo obbligatorio blocca il modulo finché non è compilato. Non lo chiedono la modifica rapida, le azioni su più anomalie e gli assistenti AI.')" flush>
			<div class="adm-table-wrap">
			<table class="adm-table sys-moments">
				<thead><tr><th scope="col">{{ __('Momento') }}</th><th scope="col" class="is-center">{{ __('Visibile') }}</th><th scope="col" class="is-center">{{ __('Obbligatorio') }}</th></tr></thead>
				<tbody>
@foreach (CustomFieldManager::MOMENTS as $context => [$label, $help])
					<tr wire:key="moment-{{ $context }}">
						<th scope="row"><span class="adm-main">{{ __($label) }}</span><span class="adm-sub">{{ __($help) }}</span></th>
						<td class="is-center"><x-admin.switch compact :label="__('Visibile in :label', ['label' => mb_strtolower(__($label))])" wire:model.live="flags.display_{{ $context }}" /></td>
						<td class="is-center"><x-admin.switch compact :label="__('Obbligatorio in :label', ['label' => mb_strtolower(__($label))])" wire:model.live="flags.require_{{ $context }}" /></td>
					</tr>
@endforeach
				</tbody>
			</table>
			</div>
		</x-admin.card>

		<x-admin.card :title="__('In quali progetti')">
			<div class="adm-field">
@if ($projects->isEmpty())
				<span class="adm-hint">{{ __('Non c\'è ancora nessun progetto.') }}</span>
@else
				<div class="adm-chips" role="group" aria-label="{{ __('Progetti collegati') }}">
@foreach ($projects as $project)
					<label class="adm-chip" wire:key="project-{{ $project->id }}"><input type="checkbox" value="{{ $project->id }}" wire:model.live="projectIds">{{ $project->name }}{{ $project->is_active ? '' : ' '.__('(non attivo)') }}</label>
@endforeach
				</div>
@if ($projectIds === [])
				<p class="adm-hint">{{ __('Senza almeno un progetto il campo non compare da nessuna parte.') }}</p>
@elseif ($valueCount > 0)
				<p class="adm-hint">{{ __('Se scolleghi un progetto i valori già scritti non si perdono: tornano visibili ricollegandolo.') }}</p>
@endif
@endif
@error('projectIds.*')
				<span class="field-error" role="alert">{{ $message }}</span>
@enderror
			</div>
		</x-admin.card>

		<x-admin.card :title="__('Chi può usarlo')">
			<div class="adm-form">
				<x-admin.field :label="__('Lo vede')" for="cf-read" error="readRole" :hint="__('Gli altri non ne vedono mai il valore, neanche in esportazioni e API.')">
					<select id="cf-read" wire:model="readRole" data-ui-search="false">@foreach ($roles as $role)<option value="{{ $role }}">{{ $loop->first ? __('Chiunque veda l\'anomalia') : __('Da :role in su', ['role' => Roles::label($role)]) }}</option>@endforeach</select>
				</x-admin.field>
				<x-admin.field :label="__('Lo compila')" for="cf-write" error="writeRole" :hint="__('Chi non può compilarlo non viene bloccato se è obbligatorio.')">
					<select id="cf-write" wire:model="writeRole" data-ui-search="false">@foreach ($roles as $role)<option value="{{ $role }}">{{ $loop->first ? __('Chiunque veda l\'anomalia') : __('Da :role in su', ['role' => Roles::label($role)]) }}</option>@endforeach</select>
				</x-admin.field>
			</div>
		</x-admin.card>

@if ($hasFormat || $errors->hasAny(['validRegexp', 'lengthMin', 'lengthMax']))
		<details class="sys-details" wire:key="cf-advanced" wire:ignore.self @if ($validRegexp !== '' || (int) $lengthMin > 0 || (int) $lengthMax > 0 || $errors->hasAny(['validRegexp', 'lengthMin', 'lengthMax'])) open @endif>
			<summary>{{ __('Avanzate: lunghezza e formato') }}</summary>
			<div class="adm-form">
				<x-admin.field :label="__('Lunghezza minima')" for="cf-min" error="lengthMin" :hint="__('In caratteri. 0 = nessun limite.')">
					<input id="cf-min" type="number" min="0" max="65535" wire:model="lengthMin">
				</x-admin.field>
				<x-admin.field :label="__('Lunghezza massima')" for="cf-max" error="lengthMax" :hint="__('In caratteri. 0 = nessun limite.')">
					<input id="cf-max" type="number" min="0" max="65535" wire:model="lengthMax">
				</x-admin.field>
				<x-admin.field :label="__('Formato richiesto (espressione regolare)')" for="cf-regexp" error="validRegexp" wide>
					<input id="cf-regexp" type="text" maxlength="255" wire:model="validRegexp" autocomplete="off" spellcheck="false" placeholder="^ORD-[0-9]+$">
					<p class="adm-hint">{{ __('Si accettano solo i testi che rispettano questa regola:') }} <code>^ORD-[0-9]+$</code> {{ __('accetta «ORD-125».') }}</p>
				</x-admin.field>
			</div>
		</details>
@endif
		</div>

		<aside class="sys-preview-wrap">
			<x-admin.card :title="__('Anteprima')" icon="fa-eye" :description="__('Così lo vede chi apre un\'anomalia.')">
				<div class="sys-preview" inert wire:key="preview-{{ md5((string) json_encode($preview->only(['name', 'type', 'possible_values', 'default_value', 'require_report']))) }}">
					<span class="sys-preview-label">@if ($preview->require_report)<span class="required">*</span> @endif{{ $preview->name }}</span>
					<div>
@if ($withOptions && $options === [])
						<span class="adm-hint">{{ __('Scrivi i valori per vederli qui.') }}</span>
@else
						@include('tickets.partials.custom-field-input', ['field' => $preview, 'value' => $preview->default_value, 'context' => 'report'])
@endif
					</div>
				</div>
@unless ($flags['display_report'])
				<p class="adm-hint">{{ __('Non compare quando si apre l\'anomalia, solo nei momenti scelti.') }}</p>
@endunless
			</x-admin.card>
		</aside>
		</div>
		<div class="adm-savebar">
@if ($errors->any())
			<span class="adm-savebar-text field-error" role="alert">{{ __('Non salvato. :first', ['first' => $errors->first()]) }}</span>
@endif
			<button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ $editingId === null ? __('Crea campo') : __('Salva campo') }}</button>
			<button type="button" class="btn btn-white" wire:click="cancel">{{ __('Annulla') }}</button>
@if ($editingId !== null)
			<span class="adm-spacer"></span>
			<button type="button" class="btn btn-danger" wire:click="delete" wire:confirm="{{ __('Eliminare questo campo? :valueCount Non si può annullare. Se vuoi solo nasconderlo, scollega i progetti.', ['valueCount' => $valueCount > 0 ? ($valueCount === 1 ? __('Si perde anche il valore salvato in 1 anomalia.') : __('Si perdono anche i valori salvati in :count anomalie.', ['count' => $valueCount])) : __('Nessuna anomalia lo ha compilato.')]) }}">{{ __('Elimina campo') }}</button>
@endif
		</div>
	</form>
@endif
</x-admin.page>
