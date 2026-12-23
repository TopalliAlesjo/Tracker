{{-- bug_view_inc.php: riquadro «Visualizza dettagli anomalia» con i pulsanti. --}}
@php
    use App\Support\Ui\TicketUi;
    $viewer = auth()->user();
    $hasVersions = $ticket->project->versions()->exists();
@endphp
<div class="col-md-12 col-xs-12"><div class="widget-box widget-color-blue2"><div class="widget-header widget-header-small"><h4 class="widget-title lighter"><i class="fa fa-bars ace-icon" ></i>{{ __('Visualizza dettagli anomalia') }}</h4></div><div class="widget-body"><div class="widget-toolbox padding-8 clearfix noprint"><div class="btn-group pull-left">@if ($flags['reminder'])<a class="btn btn-primary btn-white btn-round btn-sm" href="{{ route('tickets.reminder', $ticket) }}">{{ __('Invia un promemoria') }}</a>@endif<a class="btn btn-primary btn-white btn-round btn-sm" href="#bugnotes">{{ __('Vai alle note') }}</a>@if ($history !== null)<a class="btn btn-primary btn-white btn-round btn-sm" href="#history">{{ __('Passa a Cronologia') }}</a>@endif</div><div class="btn-group pull-right">@if ($previous)<a class="btn btn-primary btn-white btn-round btn-sm" href="{{ route('tickets.show', $previous) }}">&lt;&lt;</a>@endif @if ($next)<a class="btn btn-primary btn-white btn-round btn-sm" href="{{ route('tickets.show', $next) }}">&gt;&gt;</a>@endif</div></div><div class="widget-main no-padding">@include('tickets.partials.summary-hero')<div class="table-responsive"><table class="table table-bordered table-condensed"><tbody><tr><th class="bug-description category">{{ __('Descrizione') }}</th><td class="bug-description" colspan="5"><x-formatted :text="$ticket->description" /></td></tr>@if (filled($ticket->steps_to_reproduce))<tr><th class="bug-steps-to-reproduce category">{{ __('Passaggi per riprodurre l\'anomalia') }}</th><td class="bug-steps-to-reproduce" colspan="5"><x-formatted :text="$ticket->steps_to_reproduce" /></td></tr>@endif @if (filled($ticket->additional_info))<tr><th class="bug-additional-information category">{{ __('Ulteriori informazioni') }}</th><td class="bug-additional-information" colspan="5"><x-formatted :text="$ticket->additional_info" /></td></tr>@endif<tr><th class="bug-tags category">{{ __('Etichette') }}</th><td class="bug-tags" colspan="5">@forelse ($ticket->tags as $tag)<a class="btn btn-xs btn-primary btn-white btn-round" href="{{ route('tags.show', $tag) }}" title="{{ $tag->description }}">{{ $tag->name }}</a>@if ($flags['tags_detach'] || ((int) $tag->pivot->user_id === $viewer->id && $flags['tags_attach'])) <form method="post" action="{{ route('tags.detach', [$ticket, $tag]) }}" class="inline">@csrf @method('DELETE')<button type="submit" class="btn btn-xs btn-primary btn-white btn-round" title="{{ __('Rimuovi ":tag"', ['tag' => $tag->name]) }}"><i class="fa fa-times " ></i></button></form>@endif @if (! $loop->last)&#160;@endif @empty {{ __('Nessuna etichetta assegnata') }} @endforelse</td></tr>@if ($flags['tags_attach'])<tr class="noprint"><th class="bug-attach-tags category">{{ __('Assegna etichette') }}</th><td class="bug-attach-tags" colspan="5"> <form method="post" action="{{ route('tags.attach', $ticket) }}" class="form-inline">
	@csrf
		<label class="inline small">
		{{ __('(Separa con ",")') }}	</label>
	<input type="hidden" id="tag_separator" value="," />
	<input type="text" name="tag_string" id="tag_string"
			class="input-sm" size="40" tabindex="1"			value="" />
	<select class="input-sm" tabindex="2" name="tag_select" id="tag_select" data-ui-search="false">
		<option value="0">{{ __('Etichette esistenti') }}</option>@foreach ($tags->whereNotIn('id', $ticket->tags->pluck('id')) as $tag)<option value="{{ $tag->id }}" title="{{ $tag->description }}">{{ $tag->name }}</option>@endforeach	</select>
	<input type="submit" value="{{ __('Contrassegna') }}" class="btn btn-primary btn-sm btn-white btn-round" />
	</form>
</td></tr>@endif
@if ($customFields->isNotEmpty())<tr class="spacer"><td colspan="6"></td></tr>@foreach ($customFields as $field)<tr><th class="bug-custom-field category">{{ $field->name }}</th><td class="bug-custom-field" colspan="5">@if ($field->type === 'textarea')<x-formatted :text="$customValues[$field->id] ?? ''" />@elseif ($field->type === 'email' && filled($customValues[$field->id] ?? null))<a href="mailto:{{ $customValues[$field->id] }}">{{ $customValues[$field->id] }}</a>@else{{ \App\Support\CustomFields\CustomFields::display($field, $customValues[$field->id] ?? null) }}@endif</td></tr>@endforeach<tr class="spacer"><td colspan="6"></td></tr>@endif
@if ($files->isNotEmpty())<tr class="noprint"><th class="bug-attach-tags category">{{ __('File allegati') }}</th><td class="bug-attach-tags" colspan="5">@foreach ($files as $file)@include('tickets.partials.attachment')@endforeach</td></tr>@endif
<tr class="spacer"><td colspan="6"></td></tr></tbody>@if (empty($hideButtons))<tfoot><tr class="bottom-buttons noprint"><td colspan="6"><div class="btn-group issue-actions">
@if ($flags['update'])<div class="pull-left padding-right-8"><form method="get" action="{{ route('tickets.edit', $ticket) }}" class="form-inline">
	<fieldset>
		<input type="submit" data-shortcut="edit" class="btn btn-primary btn-sm btn-round btn-solid" value="{{ __('Modifica') }}" />
	</fieldset></form>
</div>@endif
@if ($flags['assign'])<div class="pull-left padding-right-8"><form method="post" action="{{ route('tickets.assign', $ticket) }}" class="form-inline">@csrf<input type="submit" class="btn btn-primary btn-sm btn-white btn-round" value="{{ __('Assegna a:') }}" /> <select class="input-sm" name="handler_id">@php($defaultSet = false)@if ($ticket->handler_id !== $viewer->id && $assignees->contains('id', $viewer->id))<option value="{{ $viewer->id }}" selected="selected">{{ __('[me stesso]') }}</option>@php($defaultSet = true)@endif @if ($ticket->handler_id !== $ticket->reporter_id && $assignees->contains('id', $ticket->reporter_id))<option value="{{ $ticket->reporter_id }}" @selected(! $defaultSet)>{{ __('[Segnalata da]') }}</option>@endif @if ($ticket->handler_id !== null)<option value="0">&nbsp;</option>@endif @foreach ($assignees as $assignee)<option value="{{ $assignee->id }}" >{{ TicketUi::userOption($assignee) }}</option>@endforeach</select>
</form>
</div>@endif
@if ($statusTargets->isNotEmpty())<div class="pull-left padding-right-8"><form method="get" action="{{ route('tickets.status', $ticket) }}" class="form-inline"><input type="submit" class="btn btn-primary btn-sm btn-white btn-round" value="{{ __('Cambia stato in:') }}" /> <select name="new_status" class="input-sm">@foreach ($statusTargets->sortBy(fn ($s) => $s->legacy_id ?? 1000 + $s->position) as $target)<option value="{{ $target->id }}" @selected($loop->first)>{{ $target->label() }}</option>@endforeach</select>
<input type="hidden" name="change_type" value="change_status" />
</form>
</div>@endif
@if ($flags['unmonitor'])<div class="pull-left padding-right-2"><form method="post" action="{{ route('tickets.monitor', $ticket) }}" class="form-inline">
	<fieldset>@csrf<input type="hidden" name="action" value="unmonitor" />
		<input type="submit" class="btn btn-primary btn-sm btn-white btn-round" value="{{ __('Non tenere sotto controllo') }}" data-shortcut="watch" />
	</fieldset></form>
</div>@endif
@if ($flags['monitor'])<div class="pull-left padding-right-2"><form method="post" action="{{ route('tickets.monitor', $ticket) }}" class="form-inline">
	<fieldset>@csrf<input type="hidden" name="action" value="monitor" />
		<input type="submit" class="btn btn-primary btn-sm btn-white btn-round" value="{{ __('Tieni sotto controllo') }}" data-shortcut="watch" />
	</fieldset></form>
</div>@endif
@if ($flags['sticky'])<div class="pull-left padding-right-2"><form method="post" action="{{ route('tickets.sticky', $ticket) }}" class="form-inline">
	<fieldset>@csrf
		<input type="hidden" name="action" value="{{ $ticket->is_sticky ? 'unstick' : 'stick' }}" />
		<input type="submit" class="btn btn-primary btn-sm btn-white btn-round" value="{{ $ticket->is_sticky ? __('Togli evidenza') : __('Evidenza') }}" />
	</fieldset></form>
</div>@endif
@if ($flags['clone'])<div class="pull-left padding-right-2"><form method="get" action="{{ route('tickets.create') }}" class="form-inline">
	<fieldset>
		<input type="hidden" name="m_id" value="{{ $ticket->id }}" />
		<input type="submit" class="btn btn-primary btn-sm btn-white btn-round" value="{{ __('Duplica') }}" />
	</fieldset></form>
</div>@endif
@if ($flags['reopen'])<div class="pull-left padding-right-2"><form method="get" action="{{ route('tickets.status', $ticket) }}" class="form-inline">
	<fieldset>
		<input type="hidden" name="new_status" value="{{ $reopenStatus->id }}" />
		<input type="hidden" name="change_type" value="reopen" />
		<input type="submit" class="btn btn-primary btn-sm btn-white btn-round" value="{{ __('Riapri') }}" />
	</fieldset></form>
</div>@endif
@if ($flags['close'])<div class="pull-left padding-right-2"><form method="get" action="{{ route('tickets.status', $ticket) }}" class="form-inline">
	<fieldset>
		<input type="hidden" name="new_status" value="{{ $closedStatus->id }}" />
		<input type="hidden" name="change_type" value="close" />
		<input type="submit" class="btn btn-primary btn-sm btn-white btn-round" value="{{ __('Chiudi') }}" />
	</fieldset></form>
</div>@endif
@if ($flags['move'])<div class="pull-left padding-right-2"><form method="post" action="{{ route('tickets.bulk') }}" class="form-inline">
	<fieldset>@csrf
		<input type="hidden" name="bug_arr[]" value="{{ $ticket->id }}" />
		<input type="hidden" name="action" value="MOVE" />
		<input type="submit" class="btn btn-primary btn-sm btn-white btn-round" value="{{ __('Sposta') }}" />
	</fieldset></form>
</div>@endif
@if ($flags['delete'])<div class="pull-left padding-right-2 issue-action-danger"><form method="post" action="{{ route('tickets.bulk') }}" class="form-inline">
	<fieldset>@csrf
		<input type="hidden" name="bug_arr[]" value="{{ $ticket->id }}" />
		<input type="hidden" name="action" value="DELETE" />
		<input type="submit" class="btn btn-primary btn-sm btn-white btn-round btn-danger-soft" value="{{ __('Cancella') }}" />
	</fieldset></form>
</div>@endif
</div></td></tr></tfoot>@endif</table></div></div></div></div></div>
