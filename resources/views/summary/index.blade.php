{{-- summary_page.php --}}
@extends('layouts.app')

@php
    $resolutions = \App\Support\Fields::labels('resolutions');
    $time = $summary->timeStats();
@endphp

@section('content')
<ul class="nav nav-tabs padding-18">
<li class="active"><a href="{{ route('summary') }}">{{ __('Sommario') }}</a></li>
</ul>
<div class="col-md-12 col-xs-12">
<div class="space-10"></div>
<div class="widget-box widget-color-blue2">
<div class="widget-header widget-header-small">
	<h4 class="widget-title lighter">
		<i class="fa fa-bar-chart-o ace-icon" ></i>		{{ __('Sommario') }}	</h4>
</div>
<div class="widget-body">
<div class="widget-main no-padding">
<div class="col-md-12 col-xs-12">@include('summary.charts')</div>
<!-- LEFT COLUMN -->
<div class="col-md-6 col-xs-12">
	@include('summary.table', ['heading' => __('Per progetto'), 'rows' => $summary->byProject()])
	@include('summary.table', ['heading' => __('Per stato'), 'rows' => $summary->byStatus()])
	@include('summary.table', ['heading' => __('Per gravità'), 'rows' => $summary->byEnum('severity', \App\Support\Fields::severities())])
	@include('summary.table', ['heading' => __('Per categoria'), 'rows' => $summary->byCategory()])
	<!-- TIME STATS -->
	<div class="space-10"></div>
	<div class="widget-box table-responsive">
		<table class="table table-hover table-bordered table-condensed table-striped">
		<thead>
			<tr>
				<th colspan="2">{{ __('Statistiche in giorni per la risoluzione delle anomalie') }}</th>
			</tr>
		</thead>
		<tr>
			<td>{{ __('anomalia più lunga nella risoluzione') }}</td>
			<td class="align-right">@if ($time['longest'])<a href="{{ route('tickets.show', $time['longest']) }}">{{ $time['longest']->displayId() }}</a>@endif</td>
		</tr>
		<tr>
			<td>{{ __('durata massima in stato aperto') }}</td>
			<td class="align-right">{{ $time['max'] }}</td>
		</tr>
		<tr>
			<td>{{ __('tempo medio') }}</td>
			<td class="align-right">{{ $time['average'] }}</td>
		</tr>
		<tr>
			<td>{{ __('tempo totale') }}</td>
			<td class="align-right">{{ $time['total'] }}</td>
		</tr>
	</table>
	</div>
	@include('summary.table', ['heading' => __('Statistiche per sviluppatore'), 'headClass' => '', 'rows' => $summary->byHandler()])
</div>
<!-- RIGHT COLUMN -->
<div class="col-md-6 col-xs-12">
	<!-- BY DATE -->
	<div class="space-10"></div>
	<div class="widget-box table-responsive">
		<table class="table table-hover table-bordered table-condensed table-striped">
		<thead>
			<tr>
				<th class="width-35">{{ __('Per data') }}</th>
				<th class="align-right">{{ __('Aperto') }}</th>
				<th class="align-right">{{ __('Risolto') }}</th>
				<th class="align-right">{{ __('Differenza') }}</th>
			</tr>
		</thead>
@foreach ($summary->byDate() as $row)
@php($diff = $row['opened'] - $row['resolved'])
		<tr>
				<td class="width50">{{ $row['days'] }}</td>
				<td class="align-right">@if ($row['opened'] > 0)<a class="subtle" href="{{ route('tickets.index', ['temporary' => 'y'] + $row['criteria']) }}">{{ $row['opened'] }}</a>@else 0 @endif</td>
				<td class="align-right">{{ $row['resolved'] }}</td>
				<td class="align-right{{ $diff > 0 ? ' red' : ($diff < 0 ? ' green' : '') }}">{{ $diff > 0 ? '+'.$diff : $diff }}</td>
</tr>
@endforeach
	</table>
	</div>
	<!-- MOST ACTIVE -->
	<div class="space-10"></div>
	<div class="widget-box table-responsive">
		<table class="table table-hover table-bordered table-condensed table-striped">
		<thead>
			<tr>
				<th class="width-85">{{ __('Più attivo') }}</th>
				<th class="align-right">{{ __('Punteggio') }}</th>
			</tr>
		</thead>
@foreach ($summary->mostActive() as $row)
		<tr>
<td class="small"><a href="{{ route('tickets.show', $row['ticket']) }}">{{ $row['ticket']->displayId() }}</a> - {{ $row['ticket']->summary }}</td><td class="align-right">{{ $row['score'] }}</td>
</tr>
@endforeach
	</table>
	</div>
	<!-- LONGEST OPEN -->
	<div class="space-10"></div>
	<div class="widget-box table-responsive">
		<table class="table table-hover table-bordered table-condensed table-striped">
		<thead>
			<tr>
				<th class="width-85">{{ __('durata massima in stato aperto') }}</th>
				<th class="align-right">{{ __('Giorni') }}</th>
			</tr>
		</thead>
@foreach ($summary->longestOpen() as $row)
		<tr>
<td class="small"><a href="{{ route('tickets.show', $row['ticket']) }}">{{ $row['ticket']->displayId() }}</a> - {{ $row['ticket']->summary }}</td><td class="align-right">{{ $row['days'] }}</td>
</tr>
@endforeach
	</table>
	</div>
	@include('summary.table', ['heading' => __('Per motivazione'), 'rows' => $summary->byEnum('resolution', $resolutions)])
	@include('summary.table', ['heading' => __('Per priorità'), 'rows' => $summary->byEnum('priority', \App\Support\Fields::priorities())])
	@include('summary.table', ['heading' => __('Statistiche per segnalatore'), 'rows' => $summary->byReporter()])
	<!-- REPORTER EFFECTIVENESS -->
	<div class="space-10"></div>
	<div class="widget-box table-responsive">
		<table class="table table-hover table-bordered table-condensed table-striped">
		<thead>
			<tr>
				<th class="width-35">{{ __('Segnalatore per efficacia') }}</th>
				<th class="align-right">{{ __('Gravità') }}</th>
				<th class="align-right">{{ __('Falso') }}</th>
				<th class="align-right">{{ __('Totale') }}</th>
			</tr>
		</thead>
		@foreach ($summary->reporterEffectiveness() as $row)<tr><td>{{ $row['label'] }}</td><td class="align-right">{{ $row['severity'] }}</td><td class="align-right">{{ $row['errors'] }}</td><td class="align-right">{{ $row['total'] }}</td></tr>@endforeach	</table>
	</div>
</div>
<!-- BOTTOM -->
<div class="col-md-12 col-xs-12">
@foreach ([[__('Segnalatore per motivazione'), 'reporter_id', false, '% false'], [__('Sviluppatore per motivazione'), 'handler_id', true, __('% corrette')]] as [$heading, $field, $developer, $percentLabel])
	<div class="space-10"></div>
	<div class="widget-box table-responsive">
		<table class="table table-hover table-bordered table-condensed table-striped">
		<thead>
			<tr>
				<th class="width-15">{{ $heading }}</th>
				@foreach ($resolutions as $label)<th class="align-right">{{ $label }}</th>
@endforeach
<th class="align-right">{{ __('Totale') }}</th>
<th class="align-right">{{ $percentLabel }}</th>
			</tr>
		</thead>
		@foreach ($summary->byResolution($field, $developer) as $row)<tr><td>@if ($developer)<a class="subtle" href="{{ route('tickets.index', ['temporary' => 'y', 'reporter_id' => [$row['user_id']], 'handler_id' => [$row['user_id']], 'note_user_id' => [$row['user_id']], 'status' => [0], 'match_type' => 1]) }}">{{ $row['label'] }}</a>@else{{ $row['label'] }}@endif</td>
@foreach ($row['counts'] as $resolution => $count)
<td class="align-right">@if ($count > 0)<a class="subtle" href="{{ route('tickets.index', ['temporary' => 'y', $field => [$row['user_id']], 'resolution' => [$resolution], 'status' => [0]]) }}">{{ $count }}</a>@else 0 @endif</td>
@endforeach
<td class="align-right"><a class="subtle" href="{{ route('tickets.index', ['temporary' => 'y', $field => [$row['user_id']], 'status' => [0]]) }}">{{ $row['total'] }}</a></td>
<td class="align-right">{{ $row['percent'] }}%</td>
</tr>@endforeach	</table>
	</div>
@endforeach
</div>
<div class="clearfix"></div>
<div class="space-10"></div>
</div>
</div>
</div>
</div>
@endsection
