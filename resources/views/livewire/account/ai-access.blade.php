{{-- Assistenti AI: guida per collegare un programma e chiavi personali. --}}
<div class="col-xs-12 adm">
@include('account.tabs', ['active' => 'tokens'])
<header class="adm-head">
	<div class="adm-head-text">
		<h1>{{ __('Collega il tuo assistente AI') }}</h1>
		<p>{{ __('Parla con Claude, Copilot o Codex e lascia che cerchi, legga e aggiorni le anomalie al posto tuo. Bastano due minuti.') }}</p>
	</div>
</header>
@include('livewire.mcp.guide')
<x-admin.card :title="__('Le tue chiavi')" icon="fa-key" :count="$tokens->count()" :description="__('Una per ogni programma collegato. Revoca quelle che non usi più o che hai perso.')" flush wire:key="my-keys">
@if ($tokens->isEmpty())
	<x-admin.empty icon="fa-key" :title="__('Nessuna chiave')">{{ __('Creane una al passo 2: la ritroverai qui, con l\'ultimo uso e la scadenza.') }}</x-admin.empty>
@else
	<div class="adm-table-wrap">
	<table class="adm-table">
		<thead><tr><th scope="col">{{ __('Nome') }}</th><th scope="col">{{ __('Stato') }}</th><th scope="col">{{ __('Ultimo uso') }}</th><th scope="col">{{ __('Scadenza') }}</th><th scope="col"><span class="sr-only">{{ __('Azioni') }}</span></th></tr></thead>
		<tbody>
@foreach ($tokens as $token)
@php($expired = $token->expires_at?->isPast() ?? false)
			<tr wire:key="token-{{ $token->id }}">
				<td><span class="adm-main">{{ $token->name }}</span><span class="adm-sub">{{ __('Creata il :created_at', ['created_at' => \App\Support\LocalTime::format($token->created_at, 'd/m/Y')]) }}</span></td>
				<td>@if ($expired)<span class="adm-badge is-bad">{{ __('Scaduta') }}</span>@elseif ($token->last_used_at === null)<span class="adm-badge">{{ __('Mai usata') }}</span>@elseif ($token->expires_at?->lessThan(now()->addWeek()))<span class="adm-badge is-warn">{{ __('Sta per scadere') }}</span>@else<span class="adm-badge is-ok">{{ __('Attiva') }}</span>@endif</td>
				<td>{{ $token->last_used_at?->diffForHumans() ?? '—' }}</td>
				<td>{{ \App\Support\LocalTime::format($token->expires_at, 'd/m/Y') ?? __('Non scade') }}</td>
				<td><div class="adm-actions"><button type="button" class="btn btn-danger btn-sm" wire:click="revoke({{ $token->id }})" wire:confirm="{{ __('Revocare la chiave «:token»? L\'assistente che la usa perde subito l\'accesso.', ['token' => $token->name]) }}" aria-label="{{ __('Revoca :token', ['token' => $token->name]) }}">{{ __('Revoca') }}</button></div></td>
			</tr>
@endforeach
		</tbody>
	</table>
	</div>
@endif
</x-admin.card>
</div>
