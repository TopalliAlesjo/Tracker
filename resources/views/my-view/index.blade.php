{{-- my_view_page.php + my_view_inc.php + timeline_inc.php --}}
@extends('layouts.app')

@php
    $collapsed = fn (string $id): bool => str_contains((string) ($_COOKIE['TRACKER_COLLAPSE_SETTINGS'] ?? ''), $id.':1');
@endphp

@section('content')
<div class="col-xs-12 col-md-7">
@foreach ($boxes as $id => $box)
<div id="{{ $id }}" class="widget-box widget-color-blue2 dashboard-issue-box {{ $collapsed($id) ? 'collapsed' : '' }}">
	<div class="widget-header widget-header-small">
		<h4 class="widget-title lighter">
			<i class="fa fa-list-alt ace-icon" ></i><a class="white" href="{{ $box['link'] }}">{{ $box['title'] }}</a><span class="badge">  {{ $box['total'] > 0 ? 1 : 0 }} - {{ min($box['total'], 10) }} / {{ $box['total'] }}  </span>		</h4>
		<div class="widget-toolbar no-border dashboard-issue-actions">
			<a class="btn btn-white btn-primary dashboard-view-issues hidden-xs" href="{{ $box['link'] }}">
				{{ __('Visualizza anomalie') }}				<span aria-hidden="true"><i class="fa fa-arrow-right ace-icon" ></i></span>
			</a>
			<a data-action="collapse" href="#">
				<i class="fa {{ $collapsed($id) ? 'fa-chevron-down' : 'fa-chevron-up' }} ace-icon" ></i>			</a>
		</div>
	</div>

	<div class="widget-body">
		<div class="widget-main no-padding">
			<div class="table-responsive">
				<table class="table table-bordered table-condensed table-striped table-hover">
<tbody>
@forelse ($box['tickets'] as $ticket)
<tr class="my-buglist-bug {{ $ticket->is_private ? 'my-buglist-private' : '' }}">
		<td class="nowrap width-13 my-buglist-id">
		<a href="{{ route('tickets.show', $ticket) }}">{{ $ticket->displayId() }}</a><br />{{ \App\Support\Ui\TicketUi::statusPill($ticket->status) }}<br />@if (\App\Support\Projects\ProjectPermissions::can(auth()->user(), $ticket->project, 'tickets.update'))<a class="edit" href="{{ route('tickets.edit', $ticket) }}"><i class="fa fa-pencil bigger-130 padding-2 grey" title="{{ __('Modifica') }}"></i></a>@endif{{ \App\Support\Ui\TicketUi::priorityIcon($ticket->priority) }} @if ($ticket->attachments_count > 0)<a class="attachments" href="{{ route('tickets.show', $ticket) }}#attachments" title="{{ __('Visualizza :attachments_count allegati per l\'anomalia #:id', ['attachments_count' => $ticket->attachments_count, 'id' => $ticket->id]) }}"> <i class="fa fa-paperclip fa-lg grey" title="{{ __(':attachments_count allegati', ['attachments_count' => $ticket->attachments_count]) }}"></i></a>@endif @if ($ticket->is_private)<i class="fa fa-lock fa-lg light-grey" title="{{ __('privato') }}"></i> @endif	</td>

		<td>
		@if ($currentProjectId !== $ticket->project_id)<span>[{{ $ticket->project->name }}] </span>@endif<span><a href="{{ route('tickets.show', $ticket) }}">{{ $ticket->summary }}</a></span><br />		<span class="small">{{ $ticket->category?->fullName($ticket->project_id) ?? '' }}</span><span class="small"> - @if ($ticket->updated_at->greaterThan($highlightSince))<strong>{{ \App\Support\Ui\TicketUi::dateTime($ticket->updated_at) }}</strong>@else{{ \App\Support\Ui\TicketUi::dateTime($ticket->updated_at) }}@endif</span>	</td>
</tr>
@empty
<tr><td>&#160;</td></tr>
@endforelse
</tbody>
</table>
</div>
</div>
</div>
</div>
<div class="space-10"></div>
@endforeach
</div>

<div class="col-xs-12 col-md-5">
	<div id="timeline" class="widget-box widget-color-blue2 {{ $collapsed('timeline') ? 'collapsed' : '' }}">
	<div class="widget-header widget-header-small">
		<h4 class="widget-title lighter">
			<i class="fa fa-clock-o ace-icon" ></i>			{{ __('Timeline') }}		</h4>
		<div class="widget-toolbar">
			<a data-action="collapse" href="#">
				<i class="fa {{ $collapsed('timeline') ? 'fa-chevron-down' : 'fa-chevron-up' }} 1 ace-icon bigger-125" ></i>			</a>
		</div>
	</div>

	<div class="widget-body">
		<div class="widget-toolbox">
			<div class="btn-toolbar">
&#160;&#160;<span class="label label-grey"> {{ \App\Support\Ui\TicketUi::date($start) }} </span> .. <span class="label label-grey"> {{ \App\Support\Ui\TicketUi::date($end) }} </span>&#160;&#160;<div class="btn-group"> <a class="btn btn-primary btn-xs btn-white btn-round" href="{{ route('home', ['days' => $days + 7]) }}">{{ __('Precedente') }}</a>@if ($days > 0) <a class="btn btn-primary btn-xs btn-white btn-round" href="{{ route('home', ['days' => max($days - 7, 0)]) }}">{{ __('Successiva') }}</a>@endif</div>			</div>
		</div>

		<div class="widget-main no-padding">
			<div class="profile-feed">
			</div>
		</div>

@forelse ($events as $event)
@php
    $who = '<span class="username">'.\App\Support\Ui\TicketUi::userLink($event['user']).'</span>';
    $issue = '<span class="issue_id"><a href="'.e(route('tickets.show', $event['ticket_id'])).'" title="'.e($event['ticket_title']).'">'.\App\Models\Ticket::formatId($event['ticket_id']).'</a></span>';
    $other = e((string) $event['other']);
    $sentence = match ($event['text']) {
        'created' => __(':who ha creato l\'anomalia :issue'),
        'note' => __(':who ha commentato l\'anomalia :issue'),
        'tagged' => __(':who ha etichettato l\'anomalia :issue con :tag'),
        'untagged' => __(':who ha rimosso l\'etichetta :tag dall\'anomalia :issue'),
        'file_added' => __(':who ha allegato il file :file all\'anomalia :issue'),
        'file_deleted' => __(':who ha rimosso il file :file dall\'anomalia :issue'),
        'monitor' => __(':who sta monitorando l\'anomalia :issue'),
        'unmonitor' => __(':who ha smesso di monitorare l\'anomalia :issue'),
        'assigned' => __(':who ha assegnato l\'anomalia :issue a :handler'),
        'assigned_self' => __(':who si è assegnato l\'anomalia :issue'),
        'unassigned' => __(':who ha rimosso l\'assegnazione dell\'anomalia :issue'),
        'resolved' => __(':who ha risolto l\'anomalia :issue'),
        'closed' => __(':who ha chiuso l\'anomalia :issue'),
        'reopened' => __(':who ha riaperto l\'anomalia :issue'),
        default => '',
    };
    $text = strtr(e($sentence), [
        ':who' => $who, ':issue' => $issue, ':tag' => '<span class="tag_name">'.$other.'</span>', ':file' => '<em>'.$other.'</em>',
        ':handler' => '<span class="username">'.($event['other_user'] ? \App\Support\Ui\TicketUi::userLink($event['other_user']) : $other).'</span>',
    ]);
@endphp
<div class="profile-activity clearfix"><i class="fa {{ $event['icon'] }} pull-left thumbicon btn-primary no-hover" ></i><div class="action">{!! $text !!}</div><div class="time"><i class="fa fa-clock-o ace-icon bigger-110" ></i> {{ \App\Support\Ui\TicketUi::dateTime($event['at']) }}</div></div>
@empty
<h6 class="padding-4">{{ __('Nessuna attività nell\'intervallo di tempo.') }}</h6>
@endforelse
@if ($moreEvents)
<div class="widget-toolbox"><div class="btn-toolbar"><a class="btn btn-primary btn-sm btn-white btn-round" href="{{ route('home', ['days' => $days, 'all' => 1]) }}">{{ __('Altri eventi...') }}</a></div></div>
@endif
	</div>
</div>
	<div class="space-10"></div>
</div>
@endsection
