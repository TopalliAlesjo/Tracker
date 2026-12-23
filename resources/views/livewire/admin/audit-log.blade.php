{{-- Registro delle attività amministrative (solo Tracker): frasi leggibili e filtri. --}}
<x-admin.page active="audit" :title="__('Registro attività')" :description="__('Chi ha cambiato cosa nell\'amministrazione, e quando. Le modifiche alle singole anomalie stanno nella cronologia di ciascuna.')">
	<x-admin.card flush>
		<div class="adm-toolbar sys-filters">
			<label for="a-action">{{ __('Cosa') }}
				<select id="a-action" wire:model.live="action" data-ui-search="false">
					<option value="">{{ __('Tutte le attività') }}</option>
@foreach ($groups as $group => $actions)
					<optgroup label="{{ __($group) }}">
						<option value="gruppo:{{ $group }}">{{ __(':group: tutto', ['group' => __($group)]) }}</option>
@foreach ($actions as $key => $label)
						<option value="{{ $key }}">{{ __($label) }}</option>
@endforeach
					</optgroup>
@endforeach
				</select>
			</label>
			<label for="a-person">{{ __('Chi') }}
				<select id="a-person" wire:model.live="person" data-ui-search="false">
					<option value="">{{ __('Chiunque') }}</option>
@foreach ($people as $user)
					<option value="{{ $user->id }}">{{ $user->name ?: $user->username }}</option>
@endforeach
					<option value="sistema">{{ __('Sistema o non collegato') }}</option>
				</select>
			</label>
			<label for="a-period">{{ __('Quando') }}
				<select id="a-period" wire:model.live="period" data-ui-search="false">
					<option value="">{{ __('Sempre') }}</option>
@foreach (\App\Livewire\Admin\AuditLog::PERIODS as $days => $label)
					<option value="{{ $days }}">{{ __($label) }}</option>
@endforeach
				</select>
			</label>
@if ($filtered)
			<button type="button" class="btn btn-white" wire:click="clear">{{ __('Togli i filtri') }}</button>
@endif
		</div>
@if ($entries->isEmpty())
@if ($filtered)
		<x-admin.empty icon="fa-search" :title="__('Nessuna attività con questi filtri')">{{ __('Prova ad allargare il periodo o a togliere un filtro.') }}
			<x-slot:actions><button type="button" class="btn btn-white" wire:click="clear">{{ __('Togli i filtri') }}</button></x-slot:actions>
		</x-admin.empty>
@else
		<x-admin.empty icon="fa-history" :title="__('Ancora nessuna attività')">{{ __('Qui compariranno utenti creati, progetti modificati, accessi falliti e ogni altro cambiamento fatto da Gestisci.') }}</x-admin.empty>
@endif
@else
		<div class="adm-table-wrap">
		<table class="adm-table sys-audit">
			<thead><tr><th scope="col">{{ __('Quando') }}</th><th scope="col">{{ __('Cosa è successo') }}</th><th scope="col">{{ __('Da dove') }}</th></tr></thead>
			<tbody>
@foreach ($entries as $entry)
@php($s = $describer->sentence($entry))
				<tr wire:key="audit-{{ $entry->id }}">
					<td class="nowrap" title="{{ $entry->created_at?->diffForHumans() }}">{{ \App\Support\LocalTime::format($entry->created_at) }}</td>
					<td>
						<span>@if ($s['actor'])<strong>{{ $s['actor'] }}</strong> @endif{{ $s['before'] }}@if ($s['subject'] !== null)@if ($s['url'])<a href="{{ $s['url'] }}"><strong>{{ $s['subject'] }}</strong></a>@else<strong>{{ $s['subject'] }}</strong>@endif @endif{{ $s['after'] }}</span>
@php($details = $describer->details($entry))
@if ($details !== [])
						<dl class="sys-inline">
@foreach ($details as $label => $value)
							<div><dt>{{ __($label) }}:</dt> <dd>{{ $value }}</dd></div>
@endforeach
						</dl>
@endif
					</td>
					<td class="nowrap"><span class="adm-sub">{{ $entry->ip ?? '—' }}</span></td>
				</tr>
@endforeach
			</tbody>
		</table>
		</div>
@if ($entries->hasPages())
		<div class="adm-card-foot">
			<span class="adm-hint">{{ __('Pagina :currentPage di :lastPage, :total attività', ['currentPage' => $entries->currentPage(), 'lastPage' => $entries->lastPage(), 'total' => $entries->total()]) }}</span>
			<span class="adm-spacer"></span>
			<button type="button" class="btn btn-white btn-sm" wire:click="previousPage" @disabled($entries->onFirstPage()) data-shortcut="prev-page">{{ __('Più recenti') }}</button>
			<button type="button" class="btn btn-white btn-sm" wire:click="nextPage" @disabled(! $entries->hasMorePages()) data-shortcut="next-page">{{ __('Meno recenti') }}</button>
		</div>
@endif
@endif
	</x-admin.card>
</x-admin.page>
