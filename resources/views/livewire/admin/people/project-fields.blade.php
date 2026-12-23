{{-- Campi personalizzati collegati al progetto e loro ordine nel modulo. --}}
<x-admin.card :title="__('Campi personalizzati')" icon="fa-list-ul" :description="__('Informazioni in più da chiedere nelle anomalie di questo progetto, nell\'ordine in cui compaiono.')" flush>
@can('custom_fields.manage')
	<x-slot:actions><a class="btn btn-white" href="{{ route('admin.custom-fields') }}">{{ __('Crea o modifica i campi') }}</a></x-slot:actions>
@endcan
@if ($availableFields->isNotEmpty())
	<form wire:submit="linkCustomField" class="people-toolbar-form">
		<div class="people-inline">
			<select wire:model="newCustomField" data-ui-search="false" aria-label="{{ __('Campo da collegare') }}">
				<option value="">{{ __('Scegli un campo…') }}</option>
@foreach ($availableFields as $field)
				<option value="{{ $field->id }}">{{ $field->name }}</option>
@endforeach
			</select>
			<button type="submit" class="btn btn-primary">{{ __('Collega') }}</button>
		</div>
		@error('newCustomField') <span class="field-error" role="alert">{{ $message }}</span> @enderror
	</form>
@endif
@if ($linkedFields->isEmpty())
	<x-admin.empty icon="fa-list-ul" :title="__('Nessun campo collegato')">
		{{ $availableFields->isEmpty() ? __('Prima si crea un campo, per esempio «Numero ordine», poi lo si collega ai progetti.') : __('Scegline uno qui sopra per chiederlo a chi segnala.') }}
	</x-admin.empty>
@else
	<div class="adm-table-wrap">
		<table class="adm-table people-table">
			<thead><tr><th>{{ __('Campo') }}</th><th>{{ __('Ordine') }}</th><th><span class="sr-only">{{ __('Azioni') }}</span></th></tr></thead>
			<tbody>
@foreach ($linkedFields as $field)
				<tr wire:key="cf-{{ $field->id }}">
					<td><span class="adm-main">{{ $loop->iteration }}. {{ $field->name }}</span></td>
					<td>
						<div class="people-inline">
							<button type="button" class="btn btn-white adm-icon-btn" wire:click="moveCustomField({{ $field->id }}, -1)" @disabled($loop->first) aria-label="{{ __('Sposta su :field', ['field' => $field->name]) }}" title="{{ __('Sposta su') }}"><i class="fa fa-arrow-up" aria-hidden="true"></i></button>
							<button type="button" class="btn btn-white adm-icon-btn" wire:click="moveCustomField({{ $field->id }}, 1)" @disabled($loop->last) aria-label="{{ __('Sposta giù :field', ['field' => $field->name]) }}" title="{{ __('Sposta giù') }}"><i class="fa fa-arrow-down" aria-hidden="true"></i></button>
						</div>
					</td>
					<td><div class="adm-actions"><button type="button" class="btn btn-danger" wire:click="unlinkCustomField({{ $field->id }})" aria-label="{{ __('Scollega :field', ['field' => $field->name]) }}"
						wire:confirm="{{ __('Scollegare il campo «:field» dal progetto? Non si vede più nelle anomalie; i valori già inseriti restano salvati e tornano se lo ricolleghi.', ['field' => $field->name]) }}">{{ __('Scollega') }}</button></div></td>
				</tr>
@endforeach
			</tbody>
		</table>
	</div>
@endif
</x-admin.card>
