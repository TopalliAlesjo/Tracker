{{-- bug_change_status_page.php: modulo del nuovo stato e, sotto, la pagina dell'anomalia. --}}
@extends('layouts.app')

@php use App\Support\Ui\TicketUi; @endphp

@section('content')
<div class="col-md-12 col-xs-12">
	<div id="bug-change-status-div" class="form-container">
	<form id="bug-change-status-form" name="bug_change_status_form" method="post" action="{{ route('tickets.status.update', $ticket) }}">
	<fieldset>
		@csrf
		<input type="hidden" name="status" value="{{ $newStatus->id }}" />
		<input type="hidden" name="last_updated" value="{{ $ticket->updated_at->getTimestamp() }}" />
	<div class="widget-box widget-color-blue2">
	<div class="widget-header widget-header-small">
		<h4 class="widget-title lighter">
			{{ $heading }}		</h4>
	</div>
	<div class="widget-body">
	<div class="widget-main no-padding">
	<div class="table-responsive">
	<table class="table table-bordered table-condensed table-striped">
		<thead>
@if ($unresolvedChildren)
<tr><td colspan="2"><strong>{{ __('Attenzione') }}</strong>{{ __(': non tutte le anomalie figlie di questa anomalia risultano risolte oppure chiuse.') }}<br />{{ __('Prima di') }} <strong>{{ __('risolvere/chiudere') }}</strong> {{ __('una anomalia madre, tutte le anomalie figlie dovrebbero essere risolte/chiuse.') }}</td></tr>
@endif
		</thead>
		<tbody>
@if ($showResolution)
<!-- Resolution -->
			<tr>
				<th class="category">
					<label for="resolution">{{ __('Motivazione') }}</label>
				</th>
				<td>
					<select id="resolution" name="resolution" class="input-sm">
			@foreach (\App\Support\Fields::labels('resolutions') as $value => $label)<option value="{{ $value }}" @selected((int) old('resolution', $defaultResolution) === $value)>{{ $label }}</option>@endforeach					</select>
				</td>
			</tr>
<!-- Duplicate ID -->
			<tr>
				<th class="category">
					<label for="duplicate_id">{{ __('ID duplicato') }}</label>
				</th>
				<td>
					<input type="text" class="input-sm" id="duplicate_id" name="duplicate_id" maxlength="10" value="{{ old('duplicate_id') }}" />
				</td>
			</tr>
@endif
@if ($assignees !== null)
<!-- Assigned To -->
			<tr>
				<th class="category">
					<label for="handler_id">{{ __('Assegnata a') }}</label>
				</th>
				<td>
					<select id="handler_id" name="handler_id" class="input-sm">
						<option value="0">&nbsp;</option>
						@foreach ($assignees as $assignee)<option value="{{ $assignee->id }}" @selected((int) old('handler_id', $suggestedHandler) === $assignee->id)>{{ TicketUi::userOption($assignee) }}</option>@endforeach					</select>
				</td>
			</tr>
@endif
@if ($canDueDate)
	<!-- Due date -->
	<tr>
		<th class="category">
			<label for="due_date">{{ __('Data di scadenza') }}</label>
		</th>
		<td>
			<input type="text" id="due_date" name="due_date" class="datetimepicker input-sm" size="20" maxlength="20" data-picker-locale="{{ app()->getLocale() }}" data-picker-format="Y-MM-DD HH:mm" tabindex="1" value="{{ old('due_date', $ticket->due_date ? TicketUi::dateTime($ticket->due_date) : '') }}"><i class="fa fa-calendar fa-xlg datetimepicker" ></i>		</td>
	</tr>
@endif
@if ($showFixedIn)
			<!-- Fixed in Version -->
			<tr>
				<th class="category">
					<label for="fixed_in_version">{{ __('Risolta nella versione') }}</label>
				</th>
				<td>
					<select id="fixed_in_version" name="fixed_in_version" class="input-sm">
						<option value="">&nbsp;</option>@foreach ($versions as $version)<option value="{{ $version->id }}" @selected((int) old('fixed_in_version', $ticket->fixed_in_version_id) === $version->id)>{{ $version->name }}</option>@endforeach					</select>
				</td>
			</tr>
@endif
@foreach ($statusFields as $field)
			<tr>
				<th class="category">
					@if (\App\Support\CustomFields\CustomFields::required($field, $newStatus->type->value === 'closed' ? 'closed' : 'resolved'))<span class="required">*</span> @endif<label for="custom_field_{{ $field->id }}">{{ $field->name }}</label>
				</th>
				<td>
					@include('tickets.partials.custom-field-input', ['field' => $field, 'value' => $customValues[$field->id] ?? null, 'context' => $newStatus->type->value === 'closed' ? 'closed' : 'resolved'])
				</td>
			</tr>
@endforeach
@if ($canPrivate)
			<tr>
				<th class="category">
					{{ __('Visibilità') }}				</th>
				<td>
			<input type="checkbox" id="bugnote_add_view_status" class="ace" name="private" value="1" @checked(old('private')) />
			<label class="lbl padding-6" for="bugnote_add_view_status">{{ __('privato') }}</label>
				</td>
			</tr>
@endif
			<!-- Bugnote -->
			<tr id="bug-change-status-note">
				<th class="category">
					<label for="bugnote_text">{{ __('Inserisci nota') }}</label>
				</th>
				<td>
					<x-mention-textarea name="bugnote_text" id="bugnote_text" class="form-control" cols="80" rows="7" maxlength="65535" :project="$ticket->project_id" toolbar>{{ old('bugnote_text') }}</x-mention-textarea>
				</td>
			</tr>
</tbody>
</table>
<input type="hidden" name="action_type" value="change_status" />
</div>
</div>
<div class="widget-toolbox padding-8 clearfix">
	<span class="required pull-right"> {{ __('* obbligatorio') }}</span>
	<input type="submit" class="btn btn-primary btn-white btn-round" value="{{ $button }}" />
</div>
</div>
</div>
</fieldset>
</form>
<div class="space-10"></div>
</div>
</div>
@include('tickets.partials.details', ['hideButtons' => true])
@include('tickets.partials.activities')
@include('tickets.partials.history')
@endsection
