{{-- Versioni di una nota, dalla più recente: testo e righe cambiate rispetto alla precedente. --}}
@php use App\Support\Ui\TicketUi; @endphp
<div class="note-revisions">
@if ($versions->isEmpty())
	<p class="note-revisions-empty">{{ __('Questa nota non è mai stata modificata dopo il salvataggio delle versioni.') }}</p>
@else
	<ol class="note-revisions-list">
	@foreach ($versions as $version)
		@php
			$revision = $version['revision'];
			$diff = $version['diff'];
			$added = $diff === null ? 0 : count(array_filter($diff, fn ($l) => $l['type'] === 'added'));
			$removed = $diff === null ? 0 : count(array_filter($diff, fn ($l) => $l['type'] === 'removed'));
		@endphp
		<li class="note-revision{{ $loop->first ? ' is-current' : '' }}">
			<details @if ($loop->first) open @endif>
				<summary class="note-revision-head">
					<span class="note-revision-number">{{ __('Versione :version', ['version' => $version['number']]) }}</span>
					@if ($loop->first)<span class="note-revision-badge is-current">{{ __('attuale') }}</span>@elseif ($version['number'] === 1)<span class="note-revision-badge">{{ __('originale') }}</span>@endif
					<span class="note-revision-who">{{ $revision->user ? ($revision->user->name ?: $revision->user->username) : __('utente eliminato') }}</span>
					<span class="note-revision-when"><i class="fa fa-clock-o" aria-hidden="true"></i> {{ TicketUi::dateTime($revision->created_at) }}</span>
					@if ($diff !== null && ($added > 0 || $removed > 0))<span class="note-revision-stats"><span class="is-added">+{{ $added }}</span> <span class="is-removed">−{{ $removed }}</span></span>@endif
				</summary>
				<div class="note-revision-body">
					<x-formatted :text="$revision->body" />
					@if ($version['number'] > 1)
					<details class="note-revision-diff">
						<summary>{{ __('Cosa è cambiato rispetto alla versione :version', ['version' => $version['number'] - 1]) }}</summary>
						@if ($diff === null)
						<p class="note-revisions-empty">{{ __('Testo troppo lungo per il confronto riga per riga.') }}</p>
						@else
						<pre class="note-diff">@foreach ($diff as $line)<span class="note-diff-line is-{{ $line['type'] }}"><span class="note-diff-sign" aria-hidden="true">{{ $line['type'] === 'added' ? '+' : ($line['type'] === 'removed' ? '−' : ' ') }}</span><span class="sr-only">{{ $line['type'] === 'added' ? 'aggiunta: ' : ($line['type'] === 'removed' ? 'tolta: ' : '') }}</span>{{ $line['text'] }}
</span>@endforeach</pre>
						@endif
					</details>
					@endif
				</div>
			</details>
		</li>
	@endforeach
	</ol>
@endif
</div>
