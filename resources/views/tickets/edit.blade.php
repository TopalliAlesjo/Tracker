{{-- bug_update_page.php --}}
@extends('layouts.app')

@php
    use App\Support\Fields;
    use App\Support\Ui\TicketUi;
    $hasVersions = $versions->isNotEmpty();
@endphp

@section('content')
<div class="col-md-12 col-xs-12">
<div id="bug-update" class="form-container">
	<form id="update_bug_form" method="post" action="{{ route('tickets.update', $ticket) }}"
		data-note-draft="1"
		data-draft-mode="update"
		data-draft-user-id="{{ auth()->id() }}"
		data-draft-bug-id="{{ $ticket->id }}"
		data-draft-restore="0"
		data-draft-clear="0"
		data-draft-field-selector="textarea[name='bugnote_text']"
		data-draft-private-selector="input[name='private']"
		data-draft-time-selector="input[name='time_tracking']">
		@csrf
		@method('PUT')
		<input type="hidden" name="last_updated" value="{{ $ticket->updated_at->getTimestamp() }}" />
		<div class="widget-box widget-color-blue2">
		<div class="widget-header widget-header-small">
			<h4 class="widget-title lighter">
				<i class="fa fa-comments ace-icon" ></i>				{{ __('Aggiorna anomalia') }}			</h4>
			<div class="widget-toolbar no-border">
				<div class="widget-menu">
					<a class="btn btn-primary btn-white btn-round btn-sm" href="{{ route('tickets.show', $ticket) }}">{{ __('Torna all\'anomalia') }}</a>				</div>
			</div>
		</div>
		<div class="widget-body">
		<div class="widget-main no-padding">
		<div class="table-responsive">
		<table class="table table-bordered table-condensed table-striped">
			<tbody>
<tr><th class="category">ID</th><td>{{ $ticket->displayId() }}</td><th class="category">{{ __('Progetto') }}</th><td>{{ $ticket->project->name }}</td><th class="category">@if ($categories->isNotEmpty())<span class="required">*</span> @endif<label for="category_id">{{ __('Categoria') }}</label></th><td><select tabindex="1" @required($categories->isNotEmpty()) id="category_id" name="category_id" class="input-sm"><option value="" disabled hidden @selected(! $categories->contains('id', old('category_id', $ticket->category_id)))>{{ __('(seleziona)') }}</option>
@foreach ($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id', $ticket->category_id) == $category->id)>{{ $category->fullName($ticket->project_id) }}</option>
@endforeach</select></td></tr>
<tr><th class="category"><label for="view_state">{{ __('Visibilità') }}</label></th><td>@if ($can['private'])<select tabindex="2" id="view_state" name="view_state" class="input-sm"><option value="10" @selected((int) old('view_state', $ticket->is_private ? 50 : 10) !== 50)>{{ __('pubblico') }}</option><option value="50" @selected((int) old('view_state', $ticket->is_private ? 50 : 10) === 50)>{{ __('privato') }}</option></select>@else{{ $ticket->is_private ? __('privato') : __('pubblico') }}@endif</td><th class="category">{{ __('Inserita il') }}</th><td>{{ TicketUi::dateTime($ticket->created_at) }}</td><th class="category">{{ __('Ultimo aggiornamento') }}</th><td>{{ TicketUi::dateTime($ticket->updated_at) }}</td></tr><tr class="spacer"><td colspan="6"></td></tr><tr><th class="category">{{ __('Segnalata da') }}</th><td>{{ $ticket->reporter->name ?: $ticket->reporter->username }}</td><th class="category"><label for="handler_id">{{ __('Assegnata a') }}</label></th><td>@if ($can['assign'])<select tabindex="3" id="handler_id" name="handler_id" class="input-sm"><option value="0">&nbsp;</option>@foreach ($assignees as $assignee)<option value="{{ $assignee->id }}" @selected(old('handler_id', $ticket->handler_id) == $assignee->id)>{{ TicketUi::userOption($assignee) }}</option>@endforeach</select>@else{{ TicketUi::userLink($ticket->handler) }}@endif</td><th class="category"><label for="due_date">{{ __('Data di scadenza') }}</label></th><td>@if ($can['due_date'])<div class="field-with-icon"><input type="text" id="due_date" name="due_date" class="datetimepicker input-sm" size="20" maxlength="20" data-picker-locale="it" data-picker-format="Y-MM-DD HH:mm" tabindex="4" value="{{ old('due_date', $ticket->due_date ? TicketUi::dateTime($ticket->due_date) : '') }}"><i class="fa fa-calendar fa-xlg datetimepicker" ></i></div>@else{{ $ticket->due_date ? TicketUi::dateTime($ticket->due_date) : '' }}@endif</td></tr><tr><th class="category"><label for="priority">{{ __('Priorità') }}</label></th><td><select tabindex="5" id="priority" name="priority" class="input-sm">@foreach (Fields::priorities() as $value => $label)<option value="{{ $value }}" @selected(old('priority', $ticket->priority) == $value)>{{ $label }}</option>@endforeach</select></td><th class="category"><label for="severity">{{ __('Gravità') }}</label></th><td><select tabindex="6" id="severity" name="severity" class="input-sm">@foreach (Fields::severities() as $value => $label)<option value="{{ $value }}" @selected(old('severity', $ticket->severity) == $value)>{{ $label }}</option>@endforeach</select></td><th class="category"><label for="reproducibility">{{ __('Riproducibilità') }}</label></th><td><select tabindex="7" id="reproducibility" name="reproducibility" class="input-sm">@foreach (\App\Support\Fields::labels('reproducibilities') as $value => $label)<option value="{{ $value }}" @selected(old('reproducibility', $ticket->reproducibility) == $value)>{{ $label }}</option>@endforeach</select></td></tr><tr><th class="category"><label for="status">{{ __('Stato') }}</label></th><td class="bug-status"><div class="field-with-icon"><i class="fa fa-square fa-status-box status-{{ $ticket->status_id }}-fg" ></i><select class="input-sm" tabindex="8" id="status" name="status">@foreach ($statuses as $status)<option value="{{ $status->id }}" @selected(old('status', $ticket->status_id) == $status->id)>{{ $status->label() }}</option>@endforeach</select></div></td><th class="category"><label for="resolution">{{ __('Motivazione') }}</label></th><td><select tabindex="9" id="resolution" name="resolution" class="input-sm">@foreach (\App\Support\Fields::labels('resolutions') as $value => $label)<option value="{{ $value }}" @selected(old('resolution', $ticket->resolution) == $value)>{{ $label }}</option>@endforeach</select></td><td colspan="2" class="empty-cell">&#160;</td></tr>@if ($hasVersions)<tr><th class="category"><label for="version">{{ __('Versione del prodotto') }}</label></th><td><select tabindex="10" id="version" name="version" class="input-sm"><option value="">&nbsp;</option>@foreach ($versions as $version)<option value="{{ $version->id }}" @selected(old('version', $ticket->version_id) == $version->id)>{{ $version->name }}</option>@endforeach</select></td><td colspan="4" class="empty-cell">&#160;</td></tr><tr>@if ($can['assign'])<th class="category"><label for="target_version">{{ __('Assegnata alla versione') }}</label></th><td><select tabindex="11" id="target_version" name="target_version" class="input-sm"><option value="">&nbsp;</option>@foreach ($versions->filter(fn ($v) => ! $v->is_released || $v->id === $ticket->target_version_id) as $version)<option value="{{ $version->id }}" @selected(old('target_version', $ticket->target_version_id) == $version->id)>{{ $version->name }}</option>@endforeach</select></td>@endif<th class="category"><label for="fixed_in_version">{{ __('Risolta nella versione') }}</label></th><td><select tabindex="12" id="fixed_in_version" name="fixed_in_version" class="input-sm"><option value="">&nbsp;</option>@foreach ($versions as $version)<option value="{{ $version->id }}" @selected(old('fixed_in_version', $ticket->fixed_in_version_id) == $version->id)>{{ $version->name }}</option>@endforeach</select></td><td colspan="{{ $can['assign'] ? 2 : 4 }}" class="empty-cell">&#160;</td></tr>@endif<tr class="spacer"><td colspan="6"></td></tr><tr><th class="category"><span class="required">*</span> <label for="summary">{{ __('Riassunto') }}</label></th><td colspan="5"><input tabindex="13" type="text" required id="summary" name="summary" size="105" maxlength="128" value="{{ old('summary', $ticket->summary) }}" /></td></tr><tr><th class="category"><span class="required">*</span> <label for="description">{{ __('Descrizione') }}</label></th><td colspan="5"><x-mention-textarea class="form-control" required tabindex="14" cols="80" rows="10" maxlength="65535" id="description" name="description" :project="$ticket->project_id" toolbar>{{ old('description', $ticket->description) }}</x-mention-textarea></td></tr><tr><th class="category"><label for="steps_to_reproduce">{{ __('Passaggi per riprodurre l\'anomalia') }}</label></th><td colspan="5"><textarea class="form-control" tabindex="15" cols="80" rows="10" maxlength="65535" id="steps_to_reproduce" name="steps_to_reproduce">
{{ old('steps_to_reproduce', $ticket->steps_to_reproduce) }}</textarea></td></tr><tr><th class="category"><label for="additional_information">{{ __('Ulteriori informazioni') }}</label></th><td colspan="5"><textarea class="form-control" tabindex="16" cols="80" rows="10" maxlength="65535" id="additional_information" name="additional_info">
{{ old('additional_info', $ticket->additional_info) }}</textarea></td></tr>@if ($customFields->isNotEmpty())<tr class="spacer"><td colspan="6"></td></tr>@foreach ($customFields as $field)<tr><th class="category">@if (in_array($field->id, $customWritable, true) && \App\Support\CustomFields\CustomFields::required($field, 'update'))<span class="required">*</span> @endif<label for="custom_field_{{ $field->id }}">{{ $field->name }}</label></th><td colspan="5">@if (in_array($field->id, $customWritable, true))@include('tickets.partials.custom-field-input', ['field' => $field, 'value' => $customValues[$field->id] ?? null, 'context' => 'update'])@else{{ \App\Support\CustomFields\CustomFields::display($field, $customValues[$field->id] ?? null) }}@endif</td></tr>@endforeach @endif<tr class="spacer"><td colspan="6"></td></tr><tr><th class="category"><label for="bugnote_text">{{ __('Inserisci nota') }}</label></th><td colspan="5"><x-mention-textarea tabindex="17" id="bugnote_text" name="bugnote_text" class="form-control" cols="80" rows="7" maxlength="65535" :project="$ticket->project_id" toolbar>{{ old('bugnote_text') }}</x-mention-textarea></td></tr>@if ($can['note_private'])<tr><th class="category">{{ __('privato') }}</th><td colspan="5"><label><input tabindex="18" type="checkbox" class="ace" id="private" name="private" value="1" @checked(old('private')) /><span class="lbl"></span></label></td></tr>@endif</tbody>
</table>
</div>
</div>
</div>
	<div class="widget-toolbox padding-8 clearfix">
		<input tabindex="19"   type="submit" class="btn btn-primary btn-white btn-round"
			value="{{ __('Aggiorna informazione') }}" />
	</div>
</div>
</form>
</div>
</div>
@include('tickets.partials.activities')
@endsection
