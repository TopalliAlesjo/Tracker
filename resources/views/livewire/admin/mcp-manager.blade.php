{{-- Gestisci → AI e MCP: server MCP integrato di Tracker. --}}
@php
    use App\Livewire\Admin\McpManager;
    $toolsOn = $tools->where('enabled', true)->count();
@endphp
<x-admin.page active="mcp" :title="__('AI e MCP')" :description="__('Collega un assistente AI, come Claude o Copilot, che legge e aggiorna le anomalie al posto di una persona.')">
@if (session('mcp-status'))
	<div class="alert alert-success" role="status">{{ session('mcp-status') }}</div>
@endif
	<x-admin.card :title="__('Server MCP di Tracker')" icon="fa-magic">
		<div class="sys-master">
@if ($configEnabled)
			<x-admin.switch :label="$enabled ? __('Acceso: gli assistenti AI possono collegarsi') : __('Spento: nessun assistente AI può collegarsi')"
				:hint="__('Ogni assistente ha i permessi di chi gli ha dato la chiave: vede e fa solo ciò che quella persona può fare qui. Al massimo :rateLimit richieste al minuto per utente. L\'API REST non dipende da questo interruttore: per bloccarla revoca le chiavi.', ['rateLimit' => $rateLimit])"
				wire:key="mcp-master-{{ $enabled ? 1 : 0 }}" :checked="$enabled" wire:click="toggleEnabled({{ $enabled ? 'false' : 'true' }})" wire:confirm="{{ $enabled ? __('Spegnere l\'accesso AI? Gli assistenti collegati al server MCP smettono subito di funzionare. Le chiavi restano e tornano valide quando lo riaccendi.') : __('Accendere l\'accesso AI? Chi ha già una chiave potrà usarla subito.') }}" />
@else
			<div class="alert alert-warning">{{ __('L\'accesso AI è disattivato nella configurazione del server (') }}<code>TRACKER_MCP_ENABLED=false</code>{{ __('): da questa pagina non si può accendere.') }}</div>
@endif
		</div>
		<dl class="mcp-figures">
			<div><dt>{{ __('Strumenti attivi') }}</dt><dd>{{ __(':toolsOn di :tools', ['toolsOn' => $toolsOn, 'tools' => $tools->count()]) }}</dd></div>
			<div><dt>{{ __('Chiamate negli ultimi 7 giorni') }}</dt><dd>{{ $totals['calls'] }}</dd></div>
			<div><dt>{{ __('Di cui non riuscite') }}</dt><dd @class(['mcp-bad' => $totals['errors'] > 0])>{{ $totals['errors'] }}</dd></div>
			<div><dt>{{ __('Persone che lo hanno usato') }}</dt><dd>{{ $totals['users'] }}</dd></div>
		</dl>
	</x-admin.card>

	<div><div class="adm-segments" role="group" aria-label="{{ __('Cosa mostrare') }}">
@foreach (McpManager::TABS as $key => $label)
		<button type="button" wire:click="$set('tab', '{{ $key }}')" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}">{{ __($label) }}@if ($key === 'token') <span class="adm-count">{{ $tokens->count() }}</span>@endif</button>
@endforeach
	</div></div>

@if ($tab === 'collegare')
@include('livewire.mcp.guide')
@elseif ($tab === 'strumenti')
@foreach ([[true, __('Strumenti che leggono'), __('L\'assistente guarda soltanto, non cambia nulla.'), 'fa-eye'], [false, __('Strumenti che modificano'), __('L\'assistente scrive in Tracker. Spegni quelli che non vuoi affidargli.'), 'fa-pencil']] as [$readOnly, $title, $text, $icon])
	<x-admin.card :title="$title" :icon="$icon" :description="$text" flush wire:key="tools-{{ $readOnly ? 'read' : 'write' }}">
		<div class="adm-table-wrap">
		<table class="adm-table mcp-tools">
			<thead><tr><th scope="col">{{ __('Cosa fa') }}</th><th scope="col" class="is-num">{{ __('Usi in 7 giorni') }}</th><th scope="col" class="is-num">{{ __('Errori') }}</th><th scope="col" class="is-center">{{ __('Attivo') }}</th></tr></thead>
			<tbody>
@foreach ($tools->where('read_only', $readOnly) as $tool)
				<tr wire:key="tool-{{ $tool['name'] }}" @class(['is-off' => ! $tool['enabled']])>
					<td>{{ $tool['description'] }}<span class="adm-sub"><code>{{ $tool['name'] }}</code></span></td>
					<td class="is-num">{{ $tool['calls'] }}</td>
					<td class="is-num"><span @class(['mcp-bad' => $tool['errors'] > 0])>{{ $tool['errors'] }}</span></td>
					<td class="is-center"><x-admin.switch compact :label="__('Strumento :tool', ['tool' => $tool['name']])" wire:key="switch-{{ $tool['name'] }}-{{ $tool['enabled'] ? 1 : 0 }}" :checked="$tool['enabled']" wire:click="toggleTool('{{ $tool['name'] }}', {{ $tool['enabled'] ? 'false' : 'true' }})" /></td>
				</tr>
@endforeach
			</tbody>
		</table>
		</div>
	</x-admin.card>
@endforeach
@elseif ($tab === 'token')
	<x-admin.card :title="__('Chiavi di tutti gli utenti')" :description="__('Ogni chiave è un assistente collegato. Se una persona lascia il gruppo o perde il computer, revoca la sua.')" flush wire:key="tab-token">
@if ($tokens->isEmpty())
		<x-admin.empty icon="fa-key" :title="__('Nessuna chiave')">{{ __('Nessuno ha ancora collegato un assistente. Ogni persona crea la propria chiave da Assistenti AI, nel menu a sinistra.') }}
			<x-slot:actions><button type="button" class="btn btn-primary" wire:click="$set('tab', 'collegare')">{{ __('Collega il primo assistente') }}</button></x-slot:actions>
		</x-admin.empty>
@else
		<div class="adm-table-wrap">
		<table class="adm-table">
			<thead><tr><th scope="col">{{ __('Persona') }}</th><th scope="col">{{ __('Chiave') }}</th><th scope="col">{{ __('Ultimo uso') }}</th><th scope="col">{{ __('Scadenza') }}</th><th scope="col"><span class="sr-only">{{ __('Azioni') }}</span></th></tr></thead>
			<tbody>
@foreach ($tokens as $t)
				<tr wire:key="token-{{ $t->id }}">
					<td>{{ \App\Support\Ui\TicketUi::personChip($t->tokenable instanceof \App\Models\User ? $t->tokenable : null, __('utente eliminato')) }}</td>
					<td>{{ $t->name }}<span class="adm-sub">{{ __('Creata il :created_at', ['created_at' => \App\Support\LocalTime::format($t->created_at, 'd/m/Y')]) }}</span></td>
					<td>{{ $t->last_used_at ? $t->last_used_at->diffForHumans() : __('Mai usata') }}</td>
					<td>@if ($t->expires_at?->isPast())<span class="adm-badge is-bad">{{ __('Scaduta') }}</span>@else{{ $t->expires_at ? \App\Support\LocalTime::format($t->expires_at, 'd/m/Y') : __('Non scade') }}@endif</td>
					<td><div class="adm-actions"><button type="button" class="btn btn-danger btn-sm" wire:click="revoke({{ $t->id }})" wire:confirm="{{ __('Revocare la chiave «:t»? L\'assistente che la usa smette subito di funzionare e servirà una chiave nuova.', ['t' => $t->name]) }}">{{ __('Revoca') }}</button></div></td>
				</tr>
@endforeach
			</tbody>
		</table>
		</div>
@endif
	</x-admin.card>
@else
	<x-admin.card :title="__('Ultime 40 chiamate')" :description="__('Ogni richiesta fatta dagli assistenti, con l\'esito.')" flush wire:key="tab-registro">
@if ($calls->isEmpty())
		<x-admin.empty icon="fa-list" :title="__('Ancora nessuna chiamata')">{{ __('Quando un assistente userà Tracker vedrai qui che cosa ha chiesto e se ci è riuscito.') }}</x-admin.empty>
@else
		<div class="adm-table-wrap">
		<table class="adm-table">
			<thead><tr><th scope="col">{{ __('Quando') }}</th><th scope="col">{{ __('Persona') }}</th><th scope="col">{{ __('Operazione') }}</th><th scope="col">{{ __('Esito') }}</th><th scope="col" class="is-num">{{ __('Durata') }}</th></tr></thead>
			<tbody>
@foreach ($calls as $call)
				<tr wire:key="call-{{ $call->id }}">
					<td class="nowrap">{{ \App\Support\LocalTime::format($call->created_at) }}</td>
					<td>{{ $call->user ? ($call->user->name ?: $call->user->username) : __('Sconosciuta') }}</td>
					<td><code>{{ $call->tool ?? $call->method }}</code></td>
					<td>@if ($call->ok)<span class="adm-badge is-ok">{{ __('Riuscita') }}</span>@else<span class="adm-badge is-bad">{{ __('Non riuscita') }}</span><span class="adm-sub">{{ $call->error }}</span>@endif</td>
					<td class="is-num nowrap">{{ __(':duration_ms ms', ['duration_ms' => $call->duration_ms]) }}</td>
				</tr>
@endforeach
			</tbody>
		</table>
		</div>
@endif
	</x-admin.card>
@endif
</x-admin.page>
