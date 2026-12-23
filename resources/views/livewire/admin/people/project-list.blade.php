{{-- Elenco dei progetti, con i sottoprogetti sotto il loro. --}}
<section class="adm-card">
@if ($total === 0)
	<x-admin.empty icon="fa-folder-open-o" :title="__('Non ci sono ancora progetti')">
		{{ __('Un progetto raccoglie le anomalie di un prodotto o di un cliente. Senza progetti non si può segnalare nulla.') }}
		<x-slot:actions><a class="btn btn-primary" href="{{ route('admin.projects', ['project' => 'new']) }}">{{ __('Crea il primo progetto') }}</a></x-slot:actions>
	</x-admin.empty>
@else
	<div class="adm-toolbar">
		<input type="search" wire:model.live.debounce.250ms="search" placeholder="{{ __('Cerca per nome, codice o descrizione') }}" aria-label="{{ __('Cerca progetti') }}">
	</div>
@if ($rows === [])
	<x-admin.empty icon="fa-search" :title="__('Nessun progetto trovato')">
		{{ __('Nessun progetto contiene «:search».', ['search' => $search]) }}
		<x-slot:actions><button type="button" class="btn btn-white" wire:click="$set('search', '')">{{ __('Mostra tutti') }}</button></x-slot:actions>
	</x-admin.empty>
@else
	<div class="adm-table-wrap">
		<table class="adm-table people-table">
			<thead><tr><th>{{ __('Progetto') }}</th><th>{{ __('Stato') }}</th><th>{{ __('Visibilità') }}</th><th class="is-num">{{ __('Anomalie aperte') }}</th><th class="is-num">{{ __('Versioni') }}</th><th class="is-num">{{ __('Clienti') }}</th><th><span class="sr-only">{{ __('Azioni') }}</span></th></tr></thead>
			<tbody>
@foreach ($rows as ['project' => $project, 'depth' => $depth, 'open' => $openCount])
				<tr wire:key="project-{{ $project->id }}" @class(['is-off' => ! $project->is_active])>
					<td>
						<div class="people-tree" style="padding-left: {{ min($depth, 4) * 22 }}px">
@if ($depth > 0)
							<i class="fa fa-level-up fa-rotate-90" aria-hidden="true"></i>
@endif
							<div>
								<span class="adm-main">{{ $project->name }}@if ($project->code)<span class="people-code">{{ $project->code }}</span>@endif</span>
@if ($search !== '' && $project->parent)
								<span class="adm-sub">{{ __('Sottoprogetto di :parent', ['parent' => $project->parent->name]) }}</span>
@endif
@if ($project->description)
								<span class="adm-sub people-desc">{{ \Illuminate\Support\Str::limit($project->description, 110) }}</span>
@endif
							</div>
						</div>
					</td>
					<td><span class="adm-badge {{ $project->is_active ? 'is-ok' : '' }}">{{ $project->is_active ? __('Attivo') : __('Disattivato') }}</span></td>
					<td>{{ $project->is_private ? __('Privato') : __('Pubblico') }}</td>
					<td class="is-num" data-label="{{ __('Anomalie aperte') }}">{{ $openCount }}</td>
					<td class="is-num" data-label="{{ __('Versioni') }}">{{ $project->versions_count }}</td>
					<td class="is-num" data-label="{{ __('Clienti') }}">{{ $project->members_count }}</td>
					<td><div class="adm-actions"><a class="btn btn-white" href="{{ route('admin.projects', ['project' => $project->id]) }}" aria-label="{{ __('Apri :project', ['project' => $project->name]) }}">{{ __('Apri') }}</a></div></td>
				</tr>
@endforeach
			</tbody>
		</table>
	</div>
@endif
@endif
</section>
