{{--
    Intestazione del dettaglio: titolo e tutti i dati dell'anomalia, una volta sola,
    in tre gruppi (stato, persone, contesto). Ogni riga è «etichetta | valore»
    separata da una linea, così l'occhio collega subito l'etichetta al suo valore.
--}}
@php
    use App\Support\Ui\TicketUi;
    $heroDue = $ticket->due_date ? TicketUi::dueLevel($ticket) : null;
    $canAct = empty($hideButtons);
@endphp
<div class="issue-hero">
	<div class="issue-hero-heading">
		<span class="issue-hero-id">#{{ $ticket->displayId() }}</span>
		<h2 class="issue-hero-title"><x-formatted inline :text="$ticket->summary" /></h2>
		<span class="issue-hero-flags">
			@if ($ticket->is_private)<span class="issue-hero-flag is-private"><i class="fa fa-lock" aria-hidden="true"></i> {{ __('privata') }}</span>@endif
			@if ($ticket->is_sticky)<span class="issue-hero-flag"><i class="fa fa-thumb-tack" aria-hidden="true"></i> {{ __('in primo piano') }}</span>@endif
		</span>
	</div>

	<div class="issue-facts">
		<section class="issue-facts-group" aria-labelledby="facts-state">
			<h3 id="facts-state" class="issue-facts-title"><i class="fa fa-flag-o" aria-hidden="true"></i> {{ __('Stato') }}</h3>
			<dl>
				<div class="issue-fact bug-status"><dt>{{ __('Stato') }}</dt><dd>{{ TicketUi::statusPill($ticket->status) }}</dd></div>
				<div class="issue-fact bug-resolution"><dt>{{ __('Motivazione') }}</dt><dd>{{ \App\Support\Fields::labels('resolutions')[$ticket->resolution] ?? '—' }}</dd></div>
				<div class="issue-fact bug-priority"><dt>{{ __('Priorità') }}</dt><dd>{{ TicketUi::priorityWithLabel($ticket) }}</dd></div>
				<div class="issue-fact bug-severity"><dt>{{ __('Gravità') }}</dt><dd>{{ TicketUi::severityPill($ticket) }}</dd></div>
				<div class="issue-fact bug-reproducibility"><dt>{{ __('Riproducibilità') }}</dt><dd>{{ \App\Support\Fields::labels('reproducibilities')[$ticket->reproducibility] ?? '—' }}</dd></div>
			</dl>
		</section>

		<section class="issue-facts-group" aria-labelledby="facts-people">
			<h3 id="facts-people" class="issue-facts-title"><i class="fa fa-users" aria-hidden="true"></i> {{ __('Persone') }}</h3>
			<dl>
				<div class="issue-fact bug-assigned-to"><dt>{{ __('Assegnata a') }}</dt><dd>@if ($ticket->handler){{ TicketUi::userLink($ticket->handler) }}@else<span class="issue-fact-empty">{{ __('nessuno') }}</span>@endif</dd></div>
				<div class="issue-fact bug-reporter"><dt>{{ __('Segnalata da') }}</dt><dd>{{ TicketUi::userLink($ticket->reporter) }}</dd></div>
				@if ($collaborators->isNotEmpty() || ($flags['collaborate'] && $canAct))
				<div class="issue-fact bug-collaborators"><dt>{{ __('Collaboratori') }}</dt><dd>
					@foreach ($collaborators as $collaborator)<span class="issue-chip">{{ TicketUi::userLink($collaborator) }}@if ($flags['collaborate'] && $canAct)<form method="post" action="{{ route('tickets.collaborators.remove', [$ticket, $collaborator]) }}" class="inline">@csrf @method('DELETE')<button type="submit" class="issue-chip-remove" title="{{ __('Rimuovi :username', ['username' => $collaborator->username]) }}" aria-label="{{ __('Rimuovi :username', ['username' => $collaborator->username]) }}"><i class="fa fa-times" aria-hidden="true"></i></button></form>@endif</span>@endforeach
					@if ($collaborators->isEmpty())<span class="issue-fact-empty">{{ __('nessuno') }}</span>@endif
					@if ($flags['collaborate'] && $canAct)
					<form method="post" action="{{ route('tickets.collaborators.add', $ticket) }}" class="issue-fact-form noprint">@csrf<select name="user_id" class="input-sm" aria-label="{{ __('Collaboratore') }}">@foreach ($assignees->whereNotIn('id', $collaborators->pluck('id')->push($ticket->handler_id)) as $assignee)<option value="{{ $assignee->id }}">{{ TicketUi::userOption($assignee) }}</option>@endforeach</select><input type="submit" class="btn btn-xs btn-primary btn-white btn-round" value="{{ __('Aggiungi collaboratore') }}"></form>
					@endif
				</dd></div>
				@endif
				<div class="issue-fact bug-votes"><dt>{{ __('Voti') }}</dt><dd>{{ $votes }}@if ($flags['vote'] && $canAct) <form method="post" action="{{ route('tickets.vote', $ticket) }}" class="inline">@csrf<button type="submit" class="btn btn-xs btn-primary btn-white btn-round" title="{{ $voted ? __('Ritira il voto') : __('Anche per me è importante') }}"><i class="fa fa-thumbs{{ $voted ? '' : '-o' }}-up" aria-hidden="true"></i> {{ $voted ? __('Votata') : '+1' }}</button></form>@endif</dd></div>
			</dl>
		</section>

		<section class="issue-facts-group" aria-labelledby="facts-context">
			<h3 id="facts-context" class="issue-facts-title"><i class="fa fa-folder-open-o" aria-hidden="true"></i> {{ __('Contesto e date') }}</h3>
			<dl>
				<div class="issue-fact bug-project"><dt>{{ __('Progetto') }}</dt><dd>{{ $ticket->project->name }}</dd></div>
				<div class="issue-fact bug-category"><dt>{{ __('Categoria') }}</dt><dd>@if ($ticket->category){{ $ticket->category->name }}@if ($ticket->category->project_id !== $ticket->project_id) <span class="issue-fact-empty">({{ $ticket->category->project_id === null ? 'comune' : \Illuminate\Support\Str::between($ticket->category->fullName($ticket->project_id), '[', ']') }})</span>@endif @else<span class="issue-fact-empty">—</span>@endif</dd></div>
				<div class="issue-fact bug-view-status"><dt>{{ __('Visibilità') }}</dt><dd>{{ $ticket->is_private ? __('privato') : __('pubblico') }}</dd></div>
				@if ($hasVersions && $ticket->version)<div class="issue-fact bug-product-version"><dt>{{ __('Versione del prodotto') }}</dt><dd>{{ $ticket->version->name }}</dd></div>@endif
				@if ($hasVersions && $ticket->targetVersion)<div class="issue-fact bug-target-version"><dt>{{ __('Assegnata alla versione') }}</dt><dd>{{ $ticket->targetVersion->name }}</dd></div>@endif
				@if ($hasVersions && $ticket->fixedInVersion)<div class="issue-fact bug-fixed-in-version"><dt>{{ __('Risolta nella versione') }}</dt><dd>{{ $ticket->fixedInVersion->name }}</dd></div>@endif
				<div class="issue-fact bug-date-submitted"><dt>{{ __('Inserita il') }}</dt><dd>{{ TicketUi::dateTime($ticket->created_at) }}</dd></div>
				<div class="issue-fact bug-last-modified"><dt>{{ __('Ultimo aggiornamento') }}</dt><dd>{{ TicketUi::dateTime($ticket->updated_at) }}</dd></div>
				<div class="issue-fact bug-due-date{{ $heroDue !== null ? ' due-'.$heroDue : '' }}"><dt>{{ __('Data di scadenza') }}</dt><dd>@if ($ticket->due_date)@if ($heroDue === 'overdue')<i class="fa fa-exclamation-circle" aria-hidden="true"></i> @endif{{ TicketUi::dateTime($ticket->due_date) }}@if ($heroDue === 'overdue') <span class="issue-due-note">{{ __('in ritardo') }}</span>@endif @else<span class="issue-fact-empty">{{ __('nessuna') }}</span>@endif</dd></div>
			</dl>
		</section>
	</div>
</div>
