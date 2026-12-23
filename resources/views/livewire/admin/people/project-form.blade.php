{{-- Dati del progetto: l'essenziale davanti, il resto in «Avanzate». Usato per creare e modificare. --}}
<form id="manage-proj-update-form" wire:submit="save" class="adm-stack">
	<x-admin.card :title="$project === null ? 'L\'essenziale' : __('Dati del progetto')" icon="fa-folder-open-o">
		<div class="adm-form people-form">
			<x-admin.field :label="__('Nome')" for="p-name" required error="name">
				<input id="p-name" type="text" maxlength="128" wire:model="name" autocomplete="off">
			</x-admin.field>
			<x-admin.field :label="__('Codice')" for="p-code" error="code" :hint="__('Facoltativo, 2-10 lettere o cifre. Con «PCL» l\'anomalia 120 si cerca anche come PCL‑120.')">
				<input id="p-code" type="text" maxlength="10" wire:model="code" autocomplete="off" style="text-transform: uppercase">
			</x-admin.field>
			<x-admin.field :label="__('Descrizione')" for="p-description" error="description" wide>
				<textarea id="p-description" rows="3" maxlength="2000" wire:model="description"></textarea>
			</x-admin.field>
			<div class="adm-field is-wide" role="radiogroup" aria-labelledby="p-visibility-label">
				<span class="adm-field-label" id="p-visibility-label">{{ __('Visibilità') }}</span>
				<div class="adm-choices">
					<label class="adm-choice">
						<input type="radio" name="viewState" value="10" wire:model.number="viewState">
						<span><strong>{{ __('Pubblico') }}</strong><small>{{ __('Gli avvisi delle sue anomalie arrivano anche ai webhook validi per tutti i progetti.') }}</small></span>
					</label>
					<label class="adm-choice">
						<input type="radio" name="viewState" value="50" wire:model.number="viewState">
						<span><strong>{{ __('Privato') }}</strong><small>{{ __('Gli avvisi vanno solo ai webhook collegati proprio a questo progetto.') }}</small></span>
					</label>
				</div>
				<p class="adm-hint">{{ __('In entrambi i casi gli utenti che lo vedono sono gli stessi: gli interni sempre, i clienti solo se glielo assegni.') }}</p>
			</div>
@if ($project !== null)
			<div class="adm-field is-wide">
				<x-admin.switch :label="__('Progetto attivo')" wire:model="isActive" :hint="__('Se lo spegni sparisce per tutti, amministratori compresi: niente nuove anomalie e quelle esistenti non si vedono. Non si cancella nulla: riaccendendolo torna tutto.')" />
			</div>
@endif
		</div>
	</x-admin.card>

	<section class="adm-card">
		<div class="adm-card-body">
			<details class="people-details" @if ($errors->hasAny(['parentId', 'status'])) open @endif>
				<summary>{{ __('Avanzate: sottoprogetti, fase, categorie comuni') }}</summary>
				<div class="people-advanced">
					<div class="adm-form people-form">
						<x-admin.field :label="__('Sottoprogetto di')" for="p-parent" error="parentId" :hint="__('Aprendo il progetto principale si vedono anche le anomalie dei sottoprogetti. L\'accesso dei clienti resta separato.')">
							<select id="p-parent" wire:model="parentId" data-ui-search="false">
								<option value="">{{ __('Nessuno, è un progetto principale') }}</option>
@foreach ($parents as $parent)
								<option value="{{ $parent->id }}">{{ $parent->name }}</option>
@endforeach
							</select>
						</x-admin.field>
						<x-admin.field :label="__('Fase')" for="p-status" error="status" :hint="__('Solo un\'indicazione: non cambia ciò che si può fare.')">
							<select id="p-status" wire:model="status" data-ui-search="false">
@foreach (\App\Models\Project::STATUSES as $value => $label)
								<option value="{{ $value }}">{{ ucfirst($label) }}</option>
@endforeach
							</select>
						</x-admin.field>
					</div>
					<x-admin.switch :label="__('Usa anche le categorie comuni')" wire:model="inheritCategories" :hint="__('Oltre alle sue, propone le categorie valide per tutti i progetti.')" />
@if ($project === null)
					<x-admin.switch :label="__('Progetto attivo')" wire:model="isActive" :hint="__('Spento, non lo vede nessuno finché non lo attivi.')" />
@endif
				</div>
			</details>
		</div>
	</section>

	<div class="adm-savebar">
@if ($errors->any())
		<span class="adm-savebar-text field-error" role="alert">{{ __('Non salvato. :first', ['first' => $errors->first()]) }}</span>
@else
		<span class="adm-savebar-text">{{ $project === null ? __('Potrai cambiare tutto anche dopo.') : __('Le modifiche valgono dopo il salvataggio.') }}</span>
@endif
		<a class="btn btn-white" href="{{ route('admin.projects') }}">{{ __('Annulla') }}</a>
		<button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">{{ $project === null ? __('Crea progetto') : __('Salva progetto') }}</button>
	</div>
</form>
