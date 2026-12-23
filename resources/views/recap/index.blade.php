{{-- recap_page.php --}}
@extends('layouts.app')

@section('content')
<div class="col-md-12 col-xs-12 recap-page">
	<h1>{{ __('Recap ticket') }}</h1>
	<p class="recap-intro">{{ __('Ticket completati, da testare e da rilasciare: un riepilogo delle attese da sbloccare.') }}</p>
	<div class="recap-metrics" aria-label="{{ __('Riepilogo dei ticket filtrati') }}">
	@foreach (['total' => __('Ticket in attesa'), 'urgent' => __('Immediati o urgenti'), 'stale' => __('Oltre soglia di attesa'), 'oldest' => __('Attesa massima (giorni)')] as $key => $label)
		<div class="recap-metric"><span>{{ $label }}</span><strong>{{ $report[$key] }}</strong></div>
	@endforeach
		</div>
	<div class="widget-box">
		<div class="widget-body"><div class="widget-main">
		<form method="get" action="{{ route('recap') }}" class="recap-filters">
			<div><label for="recap-status">{{ __('Stato') }}</label>
			<select id="recap-status" name="status" class="input-sm"><option value="0">{{ __('qualsiasi') }}</option>
			@foreach ($statuses as $item)
				<option value="{{ $item->id }}" @selected($status === $item->id)>{{ $item->label() }}</option>
			@endforeach
			</select></div>
			<div><label for="recap-days">{{ __('Giorni minimi nello stato') }}</label>
			<input id="recap-days" class="input-sm" type="number" min="0" max="36500" name="days" value="{{ $days }}"></div>
			<div><label for="recap-priority">{{ __('Priorità minima') }}</label>
			<select id="recap-priority" name="priority" class="input-sm"><option value="0">{{ __('qualsiasi') }}</option>
			@foreach (array_reverse(\App\Support\Fields::priorities(), true) as $value => $label)
				<option value="{{ $value }}" @selected($priority === $value)>{{ $label }}</option>
			@endforeach
			</select></div>
			<button type="submit" class="btn btn-primary btn-sm">{{ __('Applica il filtro') }}</button>
			<a href="{{ route('recap') }}" class="btn btn-sm btn-white">{{ __('Reimposta') }}</a>
		</form>
		<p id="recap-order" class="recap-help">{{ __('I ticket sono ordinati per permanenza nello stato, dalle attese più lunghe. Il selettore progetto include anche i sottoprogetti accessibili.') }}</p>
		@if (! $report['total'])
			<div class="recap-empty"><h2>{{ __('Nessun ticket corrisponde ai filtri') }}</h2><p>{{ __('Prova a ridurre i giorni minimi o a selezionare tutti gli stati e le priorità.') }}</p></div>
		@else
		<div class="table-responsive recap-table-region" role="region" aria-label="{{ __('Recap ticket') }}" tabindex="0">
		<table class="table table-striped table-bordered table-hover recap-table" aria-describedby="recap-order">
			<caption class="sr-only">{{ __('Recap ticket') }}</caption>
			<thead><tr>
			@foreach (['ID', __('Descrizione'), __('Stato'), __('Giorni nello stato'), __('Assegnata a'), __('Priorità'), __('Categoria')] as $column)
				<th scope="col">{{ $column }}</th>
			@endforeach</tr></thead><tbody>
			@foreach ($report['rows'] as $row)
			@php($ticket = $row['ticket'])
			<tr>
				<td><a href="{{ route('tickets.show', $ticket) }}">{{ $ticket->displayId() }}</a></td>
				<td class="recap-summary">{{ $ticket->summary }}<small>{{ $ticket->project->name }}</small></td>
				<td>{{ $ticket->status->label() }}</td>
				<td><span class="recap-age {{ $row['stale'] ? 'recap-overdue' : '' }}">{{ trans_choice(':count giorno|:count giorni', $row['age']) }}</span>
				@if ($row['stale'])<small class="recap-overdue-label">{{ __('Attesa oltre soglia') }}</small>@endif
				@if ($row['estimated'])<small>{{ __('Stima dalla creazione') }}</small>@endif</td>
				<td>{{ $ticket->handler ? ($ticket->handler->name ?: $ticket->handler->username) : __('Non assegnato') }}</td>
				<td><span class="recap-priority {{ $ticket->priority >= (int) config('tracker.fields.urgent_priority', 50) ? 'recap-priority-urgent' : ($ticket->priority >= (int) config('tracker.fields.high_priority', 40) ? 'recap-priority-high' : '') }}">{{ $ticket->priorityLabel() }}</span></td>
				<td>{{ $ticket->category?->name }}</td>
			</tr>
			@endforeach
		</tbody></table>
		</div>
		<nav class="recap-pagination" aria-label="{{ __('Pagine del recap') }}">
			<span>{{ __('Pagina :report di :report2 · :report3 ticket', ['report' => $report['page'], 'report2' => $report['pages'], 'report3' => $report['total']]) }}</span>
			@foreach ([-1 => __('Precedente'), 1 => __('Successiva')] as $delta => $label)
				@php($target = $report['page'] + $delta)
				@if ($target >= 1 && $target <= $report['pages'])
				<a class="btn btn-sm btn-white" href="{{ route('recap', $params + ['page' => $target]) }}">{{ $label }}</a>
				@endif
			@endforeach
		</nav>
		@endif
		<p class="recap-help">{{ __('I giorni decorrono dall’ultimo cambio di stato: note e altri aggiornamenti non azzerano l’attesa. Senza storico dei cambi di stato, la durata è stimata dalla creazione. La soglia di attesa predefinita è :config giorni ed è configurabile per progetto. I conteggi si riferiscono ai filtri correnti.', ['config' => (int) config('tracker.recap.stale_days', 7)]) }}</p>
		</div></div>
	</div>
</div>
@endsection
