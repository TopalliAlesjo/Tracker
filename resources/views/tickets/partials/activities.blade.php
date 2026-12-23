{{-- bugnote_view_inc.php: riquadro «Attività» con le note. --}}
@php
    use App\Support\Ui\TicketUi;
    use App\Support\Projects\ProjectPermissions;
    $viewer = auth()->user();
    $canSetPrivate = ProjectPermissions::can($viewer, $ticket->project, 'tickets.set_private') && ProjectPermissions::canViewPrivateNotes($viewer, $ticket->project);
    $collapsedNotes = str_contains((string) ($_COOKIE['TRACKER_COLLAPSE_SETTINGS'] ?? ''), 'bugnotes:1');
@endphp
<div class="col-md-12 col-xs-12">
<div class="space-10"></div>
<a id="attachments"></a>
<div id="bugnotes" class="widget-box widget-color-blue2 {{ $collapsedNotes ? 'collapsed' : '' }}">
<div class="widget-header widget-header-small">
	<h4 class="widget-title lighter">
		<i class="fa fa-comments ace-icon" ></i>		{{ __('Attività') }}	</h4>
	<div class="widget-toolbar">
		<a data-action="collapse" href="#">
			<i class="fa {{ $collapsedNotes ? 'fa-chevron-down' : 'fa-chevron-up' }} 1 ace-icon bigger-125" ></i>		</a>
	</div>
	</div>
	<div class="widget-body">
	<div class="widget-main no-padding">
	<div class="table-responsive">
	<table class="table table-bordered table-condensed table-striped activity-timeline">
@if ($notes->isEmpty())
<tr class="bugnotes-empty">
	<td class="center">
		{{ __('Non ci sono note relative a questa anomalia.') }}	</td>
</tr>
@endif
@foreach ($notes as $note)
@php($canEdit = empty($readonly) && ProjectPermissions::canEditVisibleNote($viewer, $note))
<tr class="bugnote visible-on-hover-toggle" id="c{{ $note->id }}">
	<td class="category note-meta-cell">
		<div class="pull-left padding-2 note-avatar">		</div>
		<div class="pull-left padding-2 note-meta">
		<p class="no-margin note-author">{{ TicketUi::userLink($note->user) }} <span class="label label-sm label-default note-role">{{ $roleLabels($note->user) }}</span></p>
		<p class="no-margin note-when">
			<span title="{{ __('Inserita il :created_at', ['created_at' => TicketUi::dateTime($note->created_at)]) }}"><i class="fa fa-clock-o" aria-hidden="true"></i> {{ TicketUi::dateTime($note->created_at) }}</span>
			<a rel="bookmark" href="{{ route('tickets.show', $ticket) }}#c{{ $note->id }}" class="note-permalink" title="{{ __('Link diretto alla nota') }}"><i class="fa fa-link" aria-hidden="true"></i> ~{{ \App\Models\Ticket::formatId($note->id) }}</a>
		</p>
@php($showVersions = ($note->revisions_count ?? 0) > 1 && ProjectPermissions::canViewNoteRevisions($viewer, $note))
@if ($note->is_private || $showVersions || ($note->updated_at && $note->created_at && $note->updated_at->greaterThan($note->created_at->copy()->addSecond())))
		<p class="no-margin note-flags">@if ($note->is_private)<span class="note-flag is-private"><x-private-icon /> {{ __('privata') }}</span>@endif @if ($note->updated_at && $note->created_at && $note->updated_at->greaterThan($note->created_at->copy()->addSecond()))<span class="note-flag" title="{{ __('Ultima modifica: :updated_at', ['updated_at' => TicketUi::dateTime($note->updated_at)]) }}"><i class="fa fa-pencil" aria-hidden="true"></i> {{ __('modificata :updated_at', ['updated_at' => TicketUi::dateTime($note->updated_at)]) }}</span>@endif @if ($showVersions)<a class="note-flag note-versions-link" href="{{ route('notes.revisions', $note) }}" data-note-revisions data-title="{{ __('Versioni della nota ~:id', ['id' => \App\Models\Ticket::formatId($note->id)]) }}" title="{{ __('Apri tutte le versioni di questa nota') }}"><i class="fa fa-history" aria-hidden="true"></i> {{ __(':revisions_count versioni', ['revisions_count' => $note->revisions_count]) }}</a>@endif</p>
@endif
		<div class="btn-group visible-on-hover note-actions">
		@if ($canEdit)
		<form method="get" action="{{ route('notes.edit', $note) }}" class="form-inline inline single-button-form">
<button type="submit" class="btn btn-primary btn-xs btn-white btn-round"><i class="fa fa-pencil" aria-hidden="true"></i> {{ __('Modifica') }}</button></form><form method="get" action="{{ route('notes.delete.confirm', $note) }}" class="form-inline inline single-button-form">
<button type="submit" class="btn btn-primary btn-xs btn-white btn-round btn-danger-soft"><i class="fa fa-trash-o" aria-hidden="true"></i> {{ __('Cancella') }}</button></form>@endif @if ($canSetPrivate && $canEdit)<form method="post" action="{{ route('notes.visibility', $note) }}" class="form-inline inline single-button-form">@csrf<input type="hidden" name="private" value="{{ $note->is_private ? 0 : 1 }}" />
<button type="submit" class="btn btn-primary btn-xs btn-white btn-round">@if ($note->is_private)<i class="fa fa-eye" aria-hidden="true"></i>@else<x-private-icon />@endif {{ $note->is_private ? __('Rendi pubblica') : __('Rendi privata') }}</button></form>@endif
		</div>
		</div>
	</td>
	<td class="bugnote-note {{ $note->is_private ? 'bugnote-private' : 'bugnote-public' }}">
	<div class="activity-note-content">
	@if ($note->is_private)<span class="note-private-badge" title="{{ __('Nota privata: la vedono solo i ruoli autorizzati') }}"><x-private-icon /> {{ __('Nota privata') }}</span>@endif
	@if ($note->note_type === 'reminder')
	@php($to = \App\Models\User::query()->whereIn('id', $note->reminderRecipients())->get())
	<strong>@if ($to->isEmpty()) {{ __('Nessun promemoria può essere inviato') }} @else {{ __('Memorandum spedito a:') }} @foreach ($to as $recipient){{ \App\Support\Ui\TicketUi::userLink($recipient) }}@if (! $loop->last), @endif @endforeach @endif</strong><br /><br />
	@endif
	@if (filled($note->body))<x-formatted :text="$note->body" />@endif
	@if ($note->time_minutes > 0 && ! empty($flags['time']))<div class="time-tracked small"><i class="fa fa-clock-o"></i> {{ __('Tempo impiegato: :time_minutes', ['time_minutes' => \App\Support\Tickets\TimeTracking::format($note->time_minutes)]) }}</div>@endif
	@foreach ($note->attachments as $file)@include('tickets.partials.attachment')@endforeach
	</div>
	</td>
</tr>
<tr class="spacer"><td colspan="2"></td></tr>
@endforeach
</table>
</div>
</div>
</div>
</div>
</div>
