{{-- billing_page.php --}}
@extends('layouts.app')
@php($fmt = fn ($m) => \App\Support\Tickets\TimeTracking::format((int) $m))

@section('content')
<div class="col-md-12 col-xs-12">
<div class="space-10"></div>
<div class="widget-box widget-color-blue2">
	<div class="widget-header widget-header-small"><h4 class="widget-title lighter"><i class="fa fa-clock-o ace-icon"></i> {{ __('Tempo impiegato') }}</h4></div>
	<div class="widget-body">
		<div class="widget-toolbox padding-8 clearfix">
			<form method="get" action="{{ route('time.report') }}" class="form-inline">
				<label for="time-from">{{ __('Dal') }}</label> <input id="time-from" type="date" name="from" class="input-sm" value="{{ $from }}">
				<label for="time-to">{{ __('al') }}</label> <input id="time-to" type="date" name="to" class="input-sm" value="{{ $to }}">
				<input type="submit" class="btn btn-primary btn-sm btn-white btn-round" value="{{ __('Mostra') }}">
				<a class="btn btn-primary btn-sm btn-white btn-round" href="{{ route('time.report', ['from' => $from, 'to' => $to, 'export' => 'csv']) }}">{{ __('Esporta CSV') }}</a>
			</form>
		</div>
		<div class="widget-main no-padding"><div class="table-responsive">
		<table class="table table-bordered table-condensed table-striped">
			<thead><tr><th>{{ __('Anomalia') }}</th><th>{{ __('Utente') }}</th><th class="align-right">{{ __('Tempo') }}</th></tr></thead>
			<tbody>
@forelse ($ticketIds as $id)
@php($ticket = $tickets->get($id))
@foreach ($details->get($id, []) as $row)
				<tr><td>@if ($loop->first)<a href="{{ route('tickets.show', $ticket) }}">{{ $ticket->displayId() }}</a>: {{ $ticket->summary }}@endif</td><td>{{ \App\Support\Ui\TicketUi::userLink($users->get($row->user_id)) }}</td><td class="align-right">{{ $fmt($row->minutes) }}</td></tr>
@endforeach
@empty
				<tr><td colspan="3">{{ __('Nessun tempo registrato nel periodo.') }}</td></tr>
@endforelse
@if ($more)
				<tr><td colspan="3">{{ __('Sono elencate le prime :ticketIds anomalie: per tutte usa «Esporta CSV». I totali comprendono tutto.', ['ticketIds' => $ticketIds->count()]) }}</td></tr>
@endif
			</tbody>
		</table>
		<table class="table table-bordered table-condensed table-striped">
			<thead><tr><th>{{ __('Utente') }}</th><th class="align-right">{{ __('Totale') }}</th></tr></thead>
			<tbody>
@foreach ($byUser as $row)
				<tr><td>{{ \App\Support\Ui\TicketUi::userLink($users->get($row->user_id)) }}</td><td class="align-right">{{ $fmt($row->minutes) }}</td></tr>
@endforeach
				<tr class="bold"><td>{{ __('Totale') }}</td><td class="align-right">{{ $fmt($total) }}</td></tr>
			</tbody>
		</table>
		</div></div>
	</div>
</div>
</div>
@endsection
