{{-- Versioni del progetto: aggiungi, avanza di stato, modifica nella riga, elimina. --}}
@php($quick = ['work' => ['toggleReleased', __('Segna rilasciata')], 'released' => ['toggleObsolete', __('Segna obsoleta')], 'obsolete' => ['toggleObsolete', __('Riprendi')]])
<x-admin.card :title="__('Nuova versione')" icon="fa-plus" :description="__('Le versioni dicono dove si trova un problema e in quale rilascio viene corretto.')">
	<form wire:submit="addVersion" class="people-add">
		<x-admin.field :label="__('Nome')" for="p-version" required error="newVersion">
			<input id="p-version" type="text" maxlength="64" wire:model="newVersion" placeholder="2.1" autocomplete="off">
		</x-admin.field>
		<x-admin.field :label="__('Data di rilascio')" for="p-version-date" error="newVersionDate" class="is-short">
			<input id="p-version-date" type="date" wire:model="newVersionDate">
		</x-admin.field>
		<x-admin.field :label="__('Descrizione')" for="p-version-description" error="newVersionDescription">
			<input id="p-version-description" type="text" maxlength="2000" wire:model="newVersionDescription">
		</x-admin.field>
		<div class="adm-actions"><button type="submit" class="btn btn-primary">{{ __('Aggiungi versione') }}</button></div>
	</form>
</x-admin.card>
<x-admin.card :title="__('Versioni')" icon="fa-cubes" :description="__('In lavorazione: compare nella roadmap. Rilasciata: compare nel changelog. Obsoleta: non si propone più a chi segnala.')" flush>
@if ($versions->isEmpty())
	<x-admin.empty icon="fa-cubes" :title="__('Nessuna versione')">{{ __('Se il prodotto non ha rilasci numerati puoi farne a meno.') }}</x-admin.empty>
@else
	<div class="adm-table-wrap">
		<table class="adm-table people-table">
			<thead><tr><th>{{ __('Versione') }}</th><th>{{ __('Stato') }}</th><th>{{ __('Data di rilascio') }}</th><th class="is-num">{{ __('Anomalie') }}</th><th><span class="sr-only">{{ __('Azioni') }}</span></th></tr></thead>
			<tbody>
@foreach ($versions as $version)
@php($state = \App\Livewire\Admin\ProjectManager::versionState($version))
@php($used = (int) $version->getAttribute('tickets_total'))
				<tr wire:key="version-{{ $version->id }}">
@if ($editingVersionId === $version->id)
					<td colspan="5">
						<form wire:submit="saveVersion" wire:keydown.escape="cancelVersion" class="people-edit-row">
							<div class="people-add">
								<x-admin.field :label="__('Nome')" for="v-name" required error="versionName"><input id="v-name" type="text" maxlength="64" wire:model="versionName" x-init="$el.focus()"></x-admin.field>
								<x-admin.field :label="__('Stato')" for="v-state" error="versionState" class="is-short">
									<select id="v-state" wire:model="versionState" data-ui-search="false">
@foreach (\App\Livewire\Admin\ProjectManager::VERSION_STATES as $key => [$label])
										<option value="{{ $key }}">{{ __($label) }}</option>
@endforeach
									</select>
								</x-admin.field>
								<x-admin.field :label="__('Data di rilascio')" for="v-date" error="versionDate" class="is-short"><input id="v-date" type="date" wire:model="versionDate"></x-admin.field>
							</div>
							<x-admin.field :label="__('Descrizione')" for="v-description" error="versionDescription"><textarea id="v-description" rows="2" maxlength="2000" wire:model="versionDescription"></textarea></x-admin.field>
							<div class="adm-actions">
								<button type="submit" class="btn btn-primary">{{ __('Salva versione') }}</button>
								<button type="button" class="btn btn-white" wire:click="cancelVersion">{{ __('Annulla') }}</button>
							</div>
						</form>
					</td>
@else
					<td><span class="adm-main">{{ $version->name }}</span>@if ($version->description)<span class="adm-sub people-desc">{{ \Illuminate\Support\Str::limit($version->description, 110) }}</span>@endif</td>
					<td><span class="adm-badge {{ \App\Livewire\Admin\ProjectManager::VERSION_STATES[$state][1] }}">{{ __(\App\Livewire\Admin\ProjectManager::VERSION_STATES[$state][0]) }}</span></td>
					<td class="people-nowrap">{{ $version->released_at?->translatedFormat('j F Y') ?? __('senza data') }}</td>
					<td class="is-num" data-label="{{ __('Anomalie') }}">{{ $used }}</td>
					<td>
						<div class="adm-actions">
							<button type="button" class="btn btn-white" wire:click="{{ $quick[$state][0] }}({{ $version->id }})" wire:loading.attr="disabled" aria-label="{{ $quick[$state][1] }}: {{ $version->name }}">{{ $quick[$state][1] }}</button>
							<button type="button" class="btn btn-white" wire:click="editVersion({{ $version->id }})" aria-label="{{ __('Modifica :version', ['version' => $version->name]) }}">{{ __('Modifica') }}</button>
							<button type="button" class="btn btn-danger" wire:click="deleteVersion({{ $version->id }})" aria-label="{{ __('Elimina :version', ['version' => $version->name]) }}"
								wire:confirm="{{ __('Eliminare la versione «:version»? :used', ['version' => $version->name, 'used' => $used === 0 ? __('Nessuna anomalia la usa.') : trans_choice(':count anomalia resta, senza questa versione.|:count anomalie restano, senza questa versione.', $used)]) }}">{{ __('Elimina') }}</button>
						</div>
					</td>
@endif
				</tr>
@endforeach
			</tbody>
		</table>
	</div>
@endif
</x-admin.card>
