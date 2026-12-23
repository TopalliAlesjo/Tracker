{{-- Guida per collegare un assistente AI. Dati: ConnectsAssistant::guideData(). --}}
@php
    use App\Support\Mcp\ConnectionGuide;
    $clientName = $client === 'altro' ? __('il programma') : $clients[$client]['name'];
    $step = $connected ? 5 : ($newToken !== null ? 3 : 2);
@endphp
@unless ($serverOn)
<div class="alert alert-warning" role="status"><strong>{{ __('L\'accesso AI è spento.') }}</strong> {{ __('Puoi preparare il collegamento, ma funzionerà solo quando un amministratore lo riaccende.') }}</div>
@endunless
<ol class="con-steps" wire:key="con-steps">
	<li class="con-step is-done">
		<span class="con-mark" aria-hidden="true">1</span>
		<div class="con-body">
			<h2>{{ __('Scegli il programma che usi') }}</h2>
			<div class="con-clients" role="radiogroup" aria-label="{{ __('Programma') }}">
@foreach ($clients as $id => $item)
				<label class="con-client" wire:key="client-{{ $id }}">
					<input type="radio" name="mcp-client" value="{{ $id }}" wire:model.live="client">
					<i class="fa {{ $item['icon'] }}" aria-hidden="true"></i>
					<span><strong>{{ $item['name'] }}</strong><small>{{ $item['kind'] }}</small></span>
				</label>
@endforeach
			</div>
		</div>
	</li>
	<li @class(['con-step', 'is-done' => $step > 2, 'is-current' => $step === 2])>
		<span class="con-mark" aria-hidden="true">@if ($step > 2)<i class="fa fa-check"></i>@else 2 @endif</span>
		<div class="con-body">
			<h2>{{ __('Crea la chiave') }}</h2>
@if ($plainToken)
			<p>{{ __('Chiave creata e già inserita qui sotto.') }} <strong>{{ __('Si vede solo adesso') }}</strong>{{ __(': se la perdi, ne crei un\'altra.') }}</p>
			<div class="con-key"><code id="mcp-new-token">{{ $plainToken }}</code><button type="button" class="btn btn-white btn-sm" data-copy="#mcp-new-token"><i class="fa fa-clipboard" aria-hidden="true"></i>{{ __('Copia') }}</button><button type="button" class="btn btn-white btn-sm" wire:click="dismissToken"><i class="fa fa-eye-slash" aria-hidden="true"></i>{{ __('Nascondi') }}</button></div>
@else
			<p>{{ __('È la chiave personale dell\'assistente: con questa vede e fa solo quello che puoi fare tu. La puoi revocare quando vuoi.') }}</p>
			<form class="con-create" wire:submit="create">
				<div class="adm-field"><label for="token-name">{{ __('Nome') }} <span class="con-optional">{{ __('facoltativo') }}</span></label><input id="token-name" type="text" maxlength="60" wire:model="name" placeholder="{{ $clients[$client]['name'] }}">@error('name')<span class="field-error" role="alert">{{ $message }}</span>@enderror</div>
				<div class="adm-field"><label for="token-days">{{ __('Vale per') }}</label><select id="token-days" wire:model="days" data-ui-search="false">
@foreach ($lifetimes as $lifetime)
					<option value="{{ $lifetime }}">{{ trans_choice(':count giorno|:count giorni', $lifetime) }}</option>
@endforeach
				</select>@error('days')<span class="field-error" role="alert">{{ $message }}</span>@enderror</div>
				<button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="create"><i class="fa fa-key" aria-hidden="true"></i>{{ __('Crea la chiave') }}</button>
			</form>
@endif
		</div>
	</li>
	<li @class(['con-step', 'is-done' => $connected, 'is-current' => $step === 3])>
		<span class="con-mark" aria-hidden="true">@if ($connected)<i class="fa fa-check"></i>@else 3 @endif</span>
		<div class="con-body">
			<h2>{{ __('Collega :clientName', ['clientName' => $clientName]) }}</h2>
			<ol class="con-how">
@foreach ($guide['before'] as $line)
				<li>{{ $line }}</li>
@endforeach
			</ol>
			<div class="mcp-snippet formatted" wire:key="snippet-{{ md5($guide['code']) }}" wire:ignore>
				<div class="mcp-snippet-head"><code>{{ $guide['where'] }}</code><button type="button" class="btn btn-primary btn-sm" data-copy="#snippet-code"><i class="fa fa-clipboard" aria-hidden="true"></i>{{ __('Copia') }}</button></div>
				<pre><code id="snippet-code" class="language-{{ $guide['language'] }}">{{ $guide['code'] }}</code></pre>
			</div>
@unless ($plainToken)
			<p class="con-note"><i class="fa fa-info-circle" aria-hidden="true"></i><span>{{ __('Crea la chiave al passo 2 e comparirà qui da sola, al posto di') }} <code>{{ __(ConnectionGuide::PLACEHOLDER) }}</code>.</span></p>
@endunless
			<ol class="con-how" start="{{ count($guide['before']) + 1 }}">
@foreach ($guide['after'] as $line)
				<li>{{ $line }}</li>
@endforeach
			</ol>
@if (ConnectionGuide::isLocal($endpoint))
			<p class="con-note"><i class="fa fa-info-circle" aria-hidden="true"></i><span>{{ __('Tracker risponde a') }} <code>{{ $endpoint }}</code>{{ __(': il collegamento funziona solo da questo computer.') }}</span></p>
@endif
		</div>
	</li>
	<li @class(['con-step', 'is-done' => $connected]) @if ($newToken !== null && ! $connected) wire:poll.4s @endif>
		<span class="con-mark" aria-hidden="true">@if ($connected)<i class="fa fa-check"></i>@else 4 @endif</span>
		<div class="con-body">
			<h2>{{ __('Verifica') }}</h2>
			<div class="con-prompt"><span>{{ __('Chiedi all\'assistente:') }}</span><q id="con-first">{{ __(ConnectionGuide::PROMPTS[0]) }}</q><button type="button" class="btn btn-white btn-sm" data-copy="#con-first"><i class="fa fa-clipboard" aria-hidden="true"></i>{{ __('Copia') }}</button></div>
			<div @class(['con-status', 'is-ok' => $connected, 'is-waiting' => $newToken !== null && ! $connected]) role="status">
@if ($connected)
				<i class="fa fa-check-circle" aria-hidden="true"></i><span><strong>{{ __('Collegato!') }}</strong> {{ __('«:newToken» ha appena parlato con Tracker.', ['newToken' => $newToken->name]) }}</span>
@elseif ($newToken !== null)
				<i class="fa fa-circle-o-notch fa-spin" aria-hidden="true"></i><span><strong>{{ __('In attesa del primo collegamento…') }}</strong> {{ __('Lascia aperta questa pagina: te lo dico appena arriva.') }}</span>
@else
				<i class="fa fa-circle-o" aria-hidden="true"></i><span>{{ __('Dopo aver creato la chiave, qui vedrai se il collegamento funziona.') }}</span>
@endif
			</div>
		</div>
	</li>
</ol>
<div class="con-more">
	<x-admin.card :title="__('Cosa puoi chiedere')" icon="fa-comments-o" wire:key="con-ask">
		<ul class="con-asks">
@foreach (array_slice(ConnectionGuide::PROMPTS, 1) as $i => $prompt)
			<li><q id="con-ask-{{ $i }}">{{ __($prompt) }}</q><button type="button" class="btn btn-white btn-sm" data-copy="#con-ask-{{ $i }}" aria-label="{{ __('Copia: :prompt', ['prompt' => __($prompt)]) }}"><i class="fa fa-clipboard" aria-hidden="true"></i>{{ __('Copia') }}</button></li>
@endforeach
		</ul>
	</x-admin.card>
	<x-admin.card :title="__('Cosa può fare')" icon="fa-shield" wire:key="con-can">
		<div class="con-can">
@foreach (['read' => [__('Legge'), 'fa-eye'], 'write' => [__('Modifica, sempre a nome tuo'), 'fa-pencil']] as $kind => [$label, $icon])
@if (isset($canDo[$kind]))
			<details @if ($kind === 'read') open @endif name="con-can"><summary><i class="fa {{ $icon }}" aria-hidden="true"></i>{{ $label }} <span class="adm-count">{{ $canDo[$kind]->count() }}</span></summary>
				<ul>@foreach ($canDo[$kind] as $tool)<li>{{ $tool['description'] }}</li>@endforeach</ul>
			</details>
@endif
@endforeach
		</div>
	</x-admin.card>
</div>
<details class="sys-details" wire:key="con-help">
	<summary>{{ __('Non funziona? Le cause più comuni') }}</summary>
	<dl class="con-faq">
		<div><dt>{{ __('«401» o «Unauthorized»') }}</dt><dd>{{ __('La chiave è scaduta, revocata o copiata a metà. Creane una nuova e sostituiscila.') }}</dd></div>
		<div><dt>{{ __('«403» o «Forbidden»') }}</dt><dd>{{ __('Il tuo ruolo non permette più di usare gli assistenti AI. Chiedi a un amministratore.') }}</dd></div>
		<div><dt>{{ __('«503»') }}</dt><dd>{{ __('Un amministratore ha spento l\'accesso AI.') }}</dd></div>
		<div><dt>{{ __('«tracker» non compare nel programma') }}</dt><dd>{{ __('Chiudi e riapri il programma. Se hai modificato un file, controlla che non manchino virgole o parentesi.') }}</dd></div>
		<div><dt>{{ __('«tracker» esiste già (Claude Code)') }}</dt><dd>{{ __('Esegui') }} <code>claude mcp remove --scope user tracker</code> {{ __('e poi ripeti il comando.') }}</dd></div>
		<div><dt>{{ __('«npx» non trovato (Claude Desktop)') }}</dt><dd>{{ __('Installa Node.js e riapri Claude.') }}</dd></div>
	</dl>
</details>
