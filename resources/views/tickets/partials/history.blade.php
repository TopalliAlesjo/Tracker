{{-- history_inc.php --}}
@if ($history !== null)
@php($collapsedHist = str_contains((string) ($_COOKIE['TRACKER_COLLAPSE_SETTINGS'] ?? ''), 'history:1'))
	<div class="col-md-12 col-xs-12">
		<div class="space-10"></div>
		<div id="history" class="widget-box widget-color-blue2 {{ $collapsedHist ? 'collapsed' : '' }}">
			<div class="widget-header widget-header-small">
				<h4 class="widget-title lighter">
					<i class="fa fa-history ace-icon" ></i>					{{ __('Storia dell\'anomalia') }}				</h4>
				<div class="widget-toolbar">
					<a data-action="collapse" href="#">
						<i class="fa {{ $collapsedHist ? 'fa-chevron-down' : 'fa-chevron-up' }} 1 ace-icon bigger-125" ></i>					</a>
				</div>
			</div>
			<div class="widget-body">
				<div class="widget-main no-padding">
					<div class="table-responsive">
	<table class="table table-bordered table-condensed table-hover table-striped">
		<thead>
			<tr>
				<th class="small-caption">
					{{ __('Modificata il') }}				</th>
				<th class="small-caption">
					{{ __('Nome utente') }}				</th>
				<th class="small-caption">
					{{ __('Campo') }}				</th>
				<th class="small-caption">
					{{ __('Cambiamento') }}				</th>
			</tr>
		</thead>
		<tbody>
@foreach ($history as $row)
@php([$fieldLabel, $change] = \App\Support\Tickets\HistoryLabels::row($row))
			<tr>
				<td class="small-caption history-date">
					{{ \App\Support\Ui\TicketUi::dateTime($row->created_at) }}				</td>
				<td class="small-caption">
					{{ \App\Support\Ui\TicketUi::userLink($row->user) }}				</td>
				<td class="small-caption">
					{{ $fieldLabel }}				</td>
				<td class="small-caption history-change">
@php([$changeOld, $changeNew] = str_contains((string) $change, ' => ') ? explode(' => ', (string) $change, 2) : [null, null])
@if ($changeOld !== null)@if (trim($changeOld) !== '')<span class="history-old">{{ $changeOld }}</span>@endif<i class="fa fa-long-arrow-right history-arrow" aria-label="{{ __('diventa') }}"></i>@if (trim($changeNew) !== '')<span class="history-new">{{ $changeNew }}</span>@else<span class="history-empty">{{ __('vuoto') }}</span>@endif @else{{ $change }}@endif
				</td>
			</tr>
@endforeach
		</tbody>
	</table>
					</div>
				</div>
			</div>
		</div>
	</div>
@endif
