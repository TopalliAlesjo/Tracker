{{-- Riquadro «Utenti che tengono sotto controllo questa anomalia» (show_monitor_list_threshold). --}}
@if ($watchers !== null)
@php($collapsedMon = str_contains((string) ($_COOKIE['TRACKER_COLLAPSE_SETTINGS'] ?? ''), 'monitors:1'))
	<div class="col-md-12 col-xs-12">
	<div class="space-10"></div>
	<div id="monitors" class="widget-box widget-color-blue2 {{ $collapsedMon ? 'collapsed' : '' }}">
		<div class="widget-header widget-header-small">
			<h4 class="widget-title lighter">
				<i class="fa fa-users ace-icon" ></i>				{{ __('Utenti che tengono sotto controllo questa anomalia') }}			</h4>
			<div class="widget-toolbar">
				<a data-action="collapse" href="#">
					<i class="fa {{ $collapsedMon ? 'fa-chevron-down' : 'fa-chevron-up' }} 1 ace-icon bigger-125" ></i>				</a>
			</div>
		</div>
		<div class="widget-body">
			<div class="widget-main no-padding">
				<div class="table-responsive">
					<table class="table table-bordered table-condensed table-striped">
	<tr>
		<th class="category width-15">
			<label for="bug_monitor_list_user_to_add">
				{{ __('Elenco utenti') }}			</label>
		</th>
		<td class="width-85">
<div class="issue-chips">@forelse ($watchers as $watcher)<span class="issue-chip">{{ \App\Support\Ui\TicketUi::userLink($watcher) }}<form method="post" action="{{ route('tickets.monitor.remove', [$ticket, $watcher]) }}" class="inline">@csrf @method('DELETE')<button type="submit" class="issue-chip-remove" title="{{ __('Rimuovi :username', ['username' => $watcher->username]) }}" aria-label="{{ __('Rimuovi :username', ['username' => $watcher->username]) }}"><i class="fa fa-times" aria-hidden="true"></i></button></form></span>@empty
	<span class="issue-fact-empty">{{ __('Nessuno ha chiesto di essere notificato su questa anomalia.') }}</span>@endforelse</div>
			<form method="post" action="{{ route('tickets.monitor.add', $ticket) }}" class="form-inline noprint issue-inline-form">
				@csrf
				<input type="text" class="input-sm" id="bug_monitor_list_user_to_add" name="user_to_add" />
				<input type="submit" class="btn btn-primary btn-sm btn-white btn-round" value="{{ __('Aggiungi') }}" />
			</form>
		</td>
	</tr>
					</table>
				</div>
			</div>
		</div>
	</div>
	</div>
@endif
