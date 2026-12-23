{{-- Il progetto in breve; ogni riquadro porta alla sua scheda. --}}
<div class="people-numbers">
	<div><strong>{{ $openTickets }}</strong>{{ $openTickets === 1 ? __('anomalia aperta') : __('anomalie aperte') }}</div>
@foreach ([
	['categories', $categories->pluck('name')->all(), __('categoria'), __('categorie')],
	['versions', $versions->pluck('name')->all(), __('versione'), __('versioni')],
	['fields', $linkedFields->pluck('name')->all(), __('campo personalizzato'), __('campi personalizzati')],
	['people', array_map(fn (array $m): string => $m['user']->name, $members), __('cliente assegnato'), __('clienti assegnati')],
] as [$key, $names, $one, $many])
	<button type="button" wire:click="showTab('{{ $key }}')"><strong>{{ count($names) }}</strong>{{ count($names) === 1 ? $one : $many }}@if ($names !== [])<small>{{ \App\Support\Ui\RoleGuide::join($names, 3) }}</small>@endif</button>
@endforeach
</div>
