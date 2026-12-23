{{-- Riepilogo del tempo impiegato (time tracking di bug_view_inc.php). --}}
@if (! empty($flags['time']) && $notes->sum('time_minutes') > 0)
<div class="col-md-12 col-xs-12 noprint">
<div class="space-10"></div>
<div id="timerecord" class="widget-box widget-color-blue2">
	<div class="widget-header widget-header-small">
		<h4 class="widget-title lighter"><i class="fa fa-clock-o ace-icon"></i> {{ __('Tempo impiegato') }}</h4>
	</div>
	<div class="widget-body"><div class="widget-main no-padding"><div class="table-responsive">
	<table class="table table-bordered table-condensed table-striped">
		<thead><tr><th>{{ __('Utente') }}</th><th class="align-right">{{ __('Tempo') }}</th></tr></thead>
		<tbody>
@foreach ($notes->where('time_minutes', '>', 0)->groupBy('user_id') as $userNotes)
			<tr><td>{{ \App\Support\Ui\TicketUi::userLink($userNotes->first()->user) }}</td><td class="align-right">{{ \App\Support\Tickets\TimeTracking::format((int) $userNotes->sum('time_minutes')) }}</td></tr>
@endforeach
			<tr class="bold"><td>{{ __('Totale') }}</td><td class="align-right">{{ \App\Support\Tickets\TimeTracking::format((int) $notes->sum('time_minutes')) }}</td></tr>
		</tbody>
	</table>
	</div></div></div>
</div>
</div>
@endif
