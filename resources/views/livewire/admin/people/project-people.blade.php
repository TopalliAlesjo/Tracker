{{-- Chi vede il progetto. Gli accessi si cambiano dalla scheda dell'utente. --}}
@php($canUsers = auth()->user()?->can('users.manage') ?? false)
@unless ($project->is_active)
<div class="alert alert-warning">{{ __('Il progetto è disattivato: finché non lo riattivi non lo vede nessuno.') }}</div>
@endunless
<x-admin.card :title="__('Clienti assegnati')" icon="fa-users" :description="__('Vedono il progetto perché glielo hai assegnato, con i limiti indicati.')" flush>
@if ($canUsers)
	<x-slot:actions><a class="btn btn-white" href="{{ route('admin.users.create', ['type' => 'client']) }}">{{ __('Nuovo cliente') }}</a></x-slot:actions>
@endif
@if ($members === [])
	<x-admin.empty icon="fa-users" :title="__('Nessun cliente assegnato')">
		{{ __('Per dare accesso a un cliente apri la sua scheda e accendi questo progetto.') }}
@if ($canUsers)
		<x-slot:actions><a class="btn btn-white" href="{{ route('admin.users', ['type' => 'client']) }}">{{ __('Vai ai clienti') }}</a></x-slot:actions>
@endif
	</x-admin.empty>
@else
	<div class="adm-table-wrap">
		<table class="adm-table people-table">
			<thead><tr><th>{{ __('Utente') }}</th><th>{{ __('Ruolo qui') }}</th><th>{{ __('Vede') }}</th><th>{{ __('Note private') }}</th><th><span class="sr-only">{{ __('Azioni') }}</span></th></tr></thead>
			<tbody>
@foreach ($members as $member)
				<tr wire:key="member-{{ $member['user']->id }}" @class(['is-off' => ! $member['user']->is_active])>
					<td>
						<div class="people-who">
							<span class="people-avatar" aria-hidden="true">{{ \App\Livewire\Admin\UserList::initials($member['user']->name) }}</span>
							<div><span class="adm-main">{{ $member['user']->name }}</span><span class="adm-sub">{{ $member['user']->username }}{{ $member['user']->is_active ? '' : ' · '.__('disattivato') }}</span></div>
						</div>
					</td>
					<td><span class="adm-badge is-info">{{ $member['role'] }}</span></td>
					<td>{{ $member['sees'] }}</td>
					<td data-label="{{ __('Note private:') }}">{{ $member['private'] ? __('Sì') : 'No' }}</td>
					<td><div class="adm-actions">@if ($canUsers)<a class="btn btn-white" href="{{ route('admin.users.edit', $member['user']) }}" aria-label="{{ __('Apri la scheda di :member', ['member' => $member['user']->name]) }}">{{ __('Apri scheda') }}</a>@endif</div></td>
				</tr>
@endforeach
			</tbody>
		</table>
	</div>
@endif
</x-admin.card>
<x-admin.card :title="__('Interni')" icon="fa-building-o" :count="$internals->count()" :description="__('Vedono sempre tutti i progetti attivi: non serve assegnarli.')">
@if ($internals->isEmpty())
	<p class="adm-hint">{{ __('Nessun utente interno attivo.') }}</p>
@else
	<div class="adm-chips">
@foreach ($internals as $internal)
@if ($canUsers)
		<a class="adm-chip" href="{{ route('admin.users.edit', $internal) }}">{{ $internal->name !== '' ? $internal->name : $internal->username }} <span class="people-count">{{ $internal->roleLabel() }}</span></a>
@else
		<span class="adm-chip">{{ $internal->name !== '' ? $internal->name : $internal->username }} <span class="people-count">{{ $internal->roleLabel() }}</span></span>
@endif
@endforeach
	</div>
@endif
</x-admin.card>
