{{-- Gestisci → Webhook (solo Tracker): elenco oppure modulo. --}}
@php
    use App\Livewire\Admin\WebhookManager;
    $eventHelp = [
        'ticket_created' => [__('Anomalia creata'), __('Quando qualcuno ne segnala una nuova.')],
        'ticket_updated' => [__('Anomalia modificata'), __('Cambiano stato, assegnazione o altri campi.')],
        'note_added' => [__('Nota aggiunta'), __('Solo le note pubbliche.')],
    ];
    $title = ! $showForm ? __('Webhook') : ($editingId === null ? __('Nuovo webhook') : __('Modifica webhook'));
@endphp
<x-admin.page active="webhooks" :title="$title" :description="$showForm ? __('Quando succede qualcosa a un\'anomalia pubblica, Tracker manda un messaggio a questo indirizzo.') : __('Avvisi automatici verso Slack, Teams o altri programmi quando succede qualcosa a un\'anomalia. Anomalie e note private non escono mai.')" :back="$showForm ? [route('admin.webhooks'), __('Torna ai webhook')] : null">
@unless ($showForm)
	<x-slot:actions><button type="button" class="btn btn-primary" wire:click="create"><i class="fa fa-plus" aria-hidden="true"></i>{{ __('Nuovo webhook') }}</button></x-slot:actions>
@endunless
@if (session('webhook-status'))
	<div class="alert alert-success" role="status" x-data x-init="window.scrollTo({ top: 0 })">{{ session('webhook-status') }}</div>
@endif
@if (session('webhook-warning'))
	<div class="alert alert-warning" role="alert" x-data x-init="window.scrollTo({ top: 0 })">{{ session('webhook-warning') }}
@if ($showForm && $current?->last_error)
		<details class="sys-raw"><summary>{{ __('Ultima risposta ricevuta') }}</summary><code>{{ $current->last_error }}</code></details>
@endif
	</div>
@endif
@if ($testingId !== null)
	<div class="alert alert-info" role="status" wire:key="testing" wire:poll.2s="checkTest"><i class="fa fa-refresh fa-spin" aria-hidden="true"></i> {{ __('Prova in corso: aspetto la risposta…') }}</div>
@endif

@if (! $showForm)
@if ($hooks->isEmpty())
	<x-admin.card flush>
		<x-admin.empty icon="fa-plug" :title="__('Ancora nessun webhook')">{{ __('Con un webhook il canale Slack o Teams della squadra riceve un messaggio appena arriva un\'anomalia. Ti serve solo l\'indirizzo che ti dà quel programma: nel modulo spieghiamo dove trovarlo.') }}
			<x-slot:actions><button type="button" class="btn btn-primary" wire:click="create">{{ __('Crea il primo webhook') }}</button></x-slot:actions>
		</x-admin.empty>
	</x-admin.card>
@else
	<x-admin.card flush>
		<div class="adm-table-wrap">
		<table class="adm-table">
			<thead><tr><th scope="col">{{ __('Nome') }}</th><th scope="col">{{ __('Avvisa quando') }}</th><th scope="col">{{ __('Progetto') }}</th><th scope="col">{{ __('Ultima chiamata') }}</th><th scope="col"><span class="sr-only">{{ __('Azioni') }}</span></th></tr></thead>
			<tbody>
@foreach ($hooks as $hook)
@php($outcome = WebhookManager::outcome($hook))
				<tr wire:key="hook-{{ $hook->id }}">
					<td><a class="adm-main" href="{{ route('admin.webhooks', ['id' => $hook->id]) }}" wire:click.prevent="edit({{ $hook->id }})">{{ $hook->name }}</a><span class="adm-sub">{{ ['slack' => __('Messaggio di testo'), 'teams' => __('Scheda di Teams')][$hook->format] ?? __('Dati JSON') }} → {{ parse_url($hook->url, PHP_URL_HOST) }}</span></td>
					<td>{{ implode(', ', array_map(fn ($event) => mb_strtolower($eventHelp[$event][0] ?? $event), $hook->events)) }}</td>
					<td>{{ $hook->project->name ?? __('Tutti i pubblici') }}</td>
					<td>
						<div class="sys-badges">
@unless ($hook->is_active)
							<span class="adm-badge">{{ __('Spento') }}</span>
@endunless
							<span @class(['adm-badge', 'is-ok' => $outcome['state'] === 'ok', 'is-bad' => $outcome['state'] === 'bad'])>{{ $outcome['label'] }}</span>
						</div>
						<span class="adm-sub">@if ($hook->last_called_at){{ $hook->last_called_at->diffForHumans() }}@endif @if ($outcome['help'] !== '')<br>{{ $outcome['help'] }}@endif</span>
					</td>
					<td><div class="adm-actions">
						<button type="button" class="btn btn-white btn-sm" wire:click="test({{ $hook->id }})" wire:loading.attr="disabled" @disabled(! $hook->is_active || $testingId !== null) @if (! $hook->is_active) title="{{ __('È spento: accendilo per provarlo') }}" @endif>{{ __('Invia prova') }}</button>
						<button type="button" class="btn btn-white btn-sm" wire:click="edit({{ $hook->id }})" aria-label="{{ __('Modifica :hook', ['hook' => $hook->name]) }}">{{ __('Modifica') }}</button>
					</div></td>
				</tr>
@endforeach
			</tbody>
		</table>
		</div>
	</x-admin.card>
@endif
@else
	<form class="adm-stack" novalidate wire:submit="save" wire:key="webhook-form-{{ $editingId ?? 'nuovo' }}">
@if ($current)
@php($outcome = WebhookManager::outcome($current))
@if ($outcome['state'] === 'bad' && ! session('webhook-warning'))
		<div class="alert alert-warning">
			<strong>{{ __('Ultima chiamata non riuscita: :outcome.', ['outcome' => $outcome['label']]) }}</strong> {{ $outcome['help'] }}
@if ($current->last_error)
			<details class="sys-raw"><summary>{{ __('Ultima risposta ricevuta') }}</summary><code>{{ $current->last_error }}</code></details>
@endif
		</div>
@endif
@endif
		<x-admin.card :title="__('Dove mandare gli avvisi')">
			<div class="adm-form">
				<x-admin.field :label="__('Che programma li riceve?')" error="format" wide>
					<div class="adm-choices">
						<label class="adm-choice"><input type="radio" name="wh-format" value="slack" wire:model.live="format"><span><strong><i class="fa fa-slack" aria-hidden="true"></i> {{ __('Slack o Mattermost') }}</strong><small>{{ __('Un messaggio pronto da leggere, con il collegamento all\'anomalia.') }}</small></span></label>
						<label class="adm-choice"><input type="radio" name="wh-format" value="teams" wire:model.live="format"><span><strong><i class="fa fa-windows" aria-hidden="true"></i> {{ __('Microsoft Teams') }}</strong><small>{{ __('Una scheda nel canale con il pulsante «Apri l\'anomalia».') }}</small></span></label>
						<label class="adm-choice"><input type="radio" name="wh-format" value="json" wire:model.live="format"><span><strong><i class="fa fa-code" aria-hidden="true"></i> {{ __('Un altro programma (JSON)') }}</strong><small>{{ __('Tutti i dati dell\'evento, firmati: per chi scrive integrazioni.') }}</small></span></label>
					</div>
				</x-admin.field>
				<x-admin.field :label="__('Indirizzo')" for="wh-url" required error="url" wide>
					<input id="wh-url" type="url" maxlength="500" wire:model="url" autocomplete="off" placeholder="{{ ['slack' => 'https://hooks.slack.com/services/…', 'teams' => 'https://….powerplatform.com/…'][$format] ?? 'https://esempio.it/webhook' }}">
@if ($format === 'slack')
					<details class="sys-raw"><summary>{{ __('Dove trovo l\'indirizzo?') }}</summary>
						<ul>
							<li><strong>Slack:</strong> {{ __('api.slack.com/apps → la tua app → «Incoming Webhooks» → «Add New Webhook», scegli il canale e copia l\'indirizzo.') }}</li>
							<li><strong>Mattermost:</strong> {{ __('«Integrazioni» → «Webhook in entrata» → «Aggiungi», scegli il canale e copia l\'indirizzo.') }}</li>
						</ul>
					</details>
@elseif ($format === 'teams')
					<details class="sys-raw"><summary>{{ __('Dove trovo l\'indirizzo?') }}</summary>
						<ul>
							<li>{{ __('In Teams apri il menu «…» del canale → «Flussi di lavoro».') }}</li>
							<li>{{ __('Scegli il modello che pubblica nel canale quando arriva una richiesta webhook, conferma il canale e copia l\'indirizzo.') }}</li>
							<li>{{ __('Gli indirizzi dei vecchi «Connettori» non funzionano più: Microsoft li ha chiusi nel 2026.') }}</li>
						</ul>
					</details>
@else
					<p class="adm-hint">{{ __('Deve accettare richieste POST con corpo JSON. Te lo fornisce chi sviluppa il programma.') }}</p>
@endif
				</x-admin.field>
				<x-admin.field :label="__('Nome')" for="wh-name" required error="name" :hint="__('Serve solo a te per riconoscerlo, per esempio «Canale assistenza».')">
					<input id="wh-name" type="text" maxlength="100" wire:model="name">
				</x-admin.field>
			</div>
		</x-admin.card>
		<x-admin.card :title="__('Quando avvisare')">
			<div class="adm-form">
				<x-admin.field :label="__('Eventi')" required error="events" wide>
					<div class="adm-choices">
@foreach ($eventHelp as $key => [$label, $help])
						<label class="adm-choice" wire:key="event-{{ $key }}"><input type="checkbox" value="{{ $key }}" wire:model="events"><span><strong>{{ $label }}</strong><small>{{ $help }}</small></span></label>
@endforeach
					</div>
				</x-admin.field>
				<x-admin.field :label="__('Per quali progetti')" for="wh-project" error="projectId" :hint="__('Un progetto privato avvisa solo i webhook scelti apposta per lui.')">
					<select id="wh-project" wire:model="projectId" data-ui-search="false"><option value="">{{ __('Tutti i progetti pubblici') }}</option>@foreach ($projects as $project)<option value="{{ $project->id }}">{{ __('Solo :project:is_private', ['project' => $project->name, 'is_private' => $project->is_private ? ' '.__('(privato)') : '']) }}</option>@endforeach</select>
				</x-admin.field>
				<div class="adm-field">
					<span class="adm-field-label">{{ __('Stato') }}</span>
					<x-admin.switch :label="__('Acceso')" :hint="__('Se lo spegni non parte nessun messaggio, ma la configurazione resta.')" wire:model="isActive" />
				</div>
			</div>
		</x-admin.card>
		<details class="sys-details" wire:ignore.self @if ($errors->has('secret')) open @endif>
			<summary>{{ __('Avanzate: segreto per la firma') }}</summary>
			<div class="adm-form">
				<x-admin.field :label="__('Segreto')" for="wh-secret" error="secret" wide>
					<input id="wh-secret" type="text" maxlength="200" wire:model="secret" autocomplete="off">
					<p class="adm-hint">{{ __('Solo per il formato JSON: chi riceve può verificare che il messaggio venga da qui, confrontando l\'intestazione') }} <code>X-Tracker-Signature</code> {{ __('(sha256=HMAC del corpo).') }}</p>
				</x-admin.field>
			</div>
		</details>
		<div class="adm-savebar">
@if ($errors->any())
			<span class="adm-savebar-text field-error" role="alert">{{ __('Non salvato. :first', ['first' => $errors->first()]) }}</span>
@endif
			<button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Salva webhook') }}</button>
			<button type="button" class="btn btn-white" wire:click="saveAndTest" wire:loading.attr="disabled" @disabled($testingId !== null)>{{ __('Salva e invia prova') }}</button>
			<button type="button" class="btn btn-white" wire:click="cancel">{{ __('Annulla') }}</button>
@if ($editingId !== null)
			<span class="adm-spacer"></span>
			<button type="button" class="btn btn-danger" wire:click="delete" wire:confirm="{{ __('Eliminare il webhook «:current»? Gli avvisi smettono subito e l\'indirizzo andrà inserito di nuovo. Se vuoi solo sospenderlo, spegnilo.', ['current' => $current->name ?? $name]) }}">{{ __('Elimina') }}</button>
@endif
		</div>
	</form>
@endif
</x-admin.page>
