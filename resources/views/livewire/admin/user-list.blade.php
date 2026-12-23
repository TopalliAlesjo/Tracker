{{-- Elenco utenti (manage_user_page.php): filtri, ricerca e collegamento alla scheda. --}}
<x-admin.page active="users" :title="__('Utenti')" :description="__('Chi può entrare in Tracker, che cosa può fare e quali progetti vede.')">
	<x-slot:actions>
		<a class="btn btn-primary" href="{{ route('admin.users.create') }}"><i class="fa fa-user-plus" aria-hidden="true"></i> {{ __('Nuovo utente') }}</a>
	</x-slot:actions>

	<section class="adm-card">
		<div class="adm-toolbar">
			<div class="adm-segments" role="group" aria-label="{{ __('Tipo di utente') }}">
@foreach ($types as $key => [$label, $total])
				<button type="button" wire:click="showType('{{ $key }}')" aria-pressed="{{ $type === $key ? 'true' : 'false' }}">{{ $label }} <span class="people-count">{{ $total }}</span></button>
@endforeach
			</div>
			<input id="search" type="search" wire:model.live.debounce.250ms="search" placeholder="{{ __('Cerca per nome, nome utente o email') }}" aria-label="{{ __('Cerca utenti') }}">
			<select wire:model.live="role" data-ui-search="false" aria-label="{{ __('Ruolo') }}">
				<option value="">{{ __('Tutti i ruoli') }}</option>
@foreach ($roles as $key)
				<option value="{{ $key }}">{{ ucfirst(\App\Support\Roles::label($key)) }}</option>
@endforeach
			</select>
			<select wire:model.live="state" data-ui-search="false" aria-label="{{ __('Stato') }}">
				<option value="">{{ __('Attivi e disattivati') }}</option>
				<option value="active">{{ __('Solo attivi') }}</option>
				<option value="inactive">{{ __('Solo disattivati') }}</option>
			</select>
		</div>
@if ($rows === [])
		<x-admin.empty icon="fa-search" :title="__('Nessun utente trovato')">
			{{ __('Prova con un altro nome o togli i filtri.') }}
			<x-slot:actions><button type="button" class="btn btn-white" wire:click="clearFilters">{{ __('Togli i filtri') }}</button></x-slot:actions>
		</x-admin.empty>
@else
		<div class="adm-table-wrap">
			<table class="adm-table people-table">
				<thead><tr><th>{{ __('Utente') }}</th><th>{{ __('Ruolo') }}</th><th>{{ __('Vede') }}</th><th>{{ __('Ultimo accesso') }}</th><th>{{ __('Stato') }}</th><th><span class="sr-only">{{ __('Azioni') }}</span></th></tr></thead>
				<tbody>
@foreach ($rows as $row)
					<tr wire:key="user-{{ $row['user']->id }}" @class(['is-off' => ! $row['user']->is_active])>
						<td>
							<div class="people-who">
								<span class="people-avatar" aria-hidden="true">{{ $row['initials'] }}</span>
								<div>
									<span class="adm-main">{{ $row['name'] }}</span>
									<span class="adm-sub">{{ $row['user']->username }} · {{ $row['user']->email }}</span>
								</div>
							</div>
						</td>
						<td><span class="adm-badge is-info">{{ ucfirst($row['user']->roleLabel()) }}</span></td>
						<td class="people-sees">
@if ($row['blind'])
							<span class="adm-badge is-warn">{{ __('Nessun progetto') }}</span>
@else
							<span title="{{ $row['seesTitle'] }}">{{ $row['sees'] }}</span>
@endif
							<span class="adm-sub">{{ $row['user']->all_projects ? __('Interno') : __('Cliente') }}</span>
						</td>
						<td class="people-nowrap" data-label="{{ __('Ultimo accesso:') }}"><span title="{{ $row['lastLoginTitle'] }}">{{ $row['lastLogin'] }}</span></td>
						<td><span class="adm-badge {{ $row['user']->is_active ? 'is-ok' : '' }}">{{ $row['user']->is_active ? __('Attivo') : __('Disattivato') }}</span></td>
						<td>
							<div class="adm-actions">
@if ($row['editable'])
								<a class="btn btn-white" href="{{ route('admin.users.edit', $row['user']) }}" aria-label="{{ __('Modifica :row', ['row' => $row['name']]) }}">{{ __('Modifica') }}</a>
@else
								<span class="adm-hint">{{ __('Ha più permessi di te') }}</span>
@endif
							</div>
						</td>
					</tr>
@endforeach
				</tbody>
			</table>
		</div>
@endif
@if ($users->hasPages())
		<footer class="adm-card-foot">
			<span class="adm-hint">{{ __('Pagina :currentPage di :lastPage, :total utenti', ['currentPage' => $users->currentPage(), 'lastPage' => $users->lastPage(), 'total' => $users->total()]) }}</span>
			<span class="adm-spacer"></span>
			<button type="button" class="btn btn-white" wire:click="previousPage" @disabled($users->onFirstPage())>{{ __('Precedente') }}</button>
			<button type="button" class="btn btn-white" wire:click="nextPage" @disabled(! $users->hasMorePages())>{{ __('Successiva') }}</button>
		</footer>
@endif
	</section>
</x-admin.page>
