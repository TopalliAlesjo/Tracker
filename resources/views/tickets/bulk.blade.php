{{-- bug_actiongroup_page.php --}}
@extends('layouts.app')

@section('content')
<div class="col-md-12 col-xs-12">
@if ($multipleProjects)
<div class="alert alert-warning"> <p class="bold">{{ __('Le anomalie che hai selezionato sono relative a progetti differenti. I seguenti parametri rispecchiano le impostazioni di tutti i progetti. Se questo non è corretto, riproponi la modifica selezionando un minor numero di anomalie.') }}</p> </div>
@endif
<div id="action-group-div" class="form-container">
	<form method="post" action="{{ route('tickets.bulk.apply') }}">
		@csrf
		<input type="hidden" name="action" value="{{ $action }}" />
@foreach ($tickets as $ticket)<input type="hidden" name="bug_arr[]" value="{{ $ticket->id }}" />@endforeach
<div class="widget-box widget-color-blue2">
<div class="widget-header widget-header-small">
	<h4 class="widget-title lighter">
		{{ __($definition['question']) }}
	</h4>
</div>
<div class="widget-body">
	<div class="widget-main no-padding">
		<div class="table-responsive">
			<table class="table table-bordered table-condensed table-striped">
			<tbody>
@if ($definition['field'] !== null)
				<tr>
					<th class="category">
						{{ __($definition['question']) }}
					</th>
					<td>
@if ($definition['field'] === 'due_date')
<input type="text" id="due_date" name="due_date" class="datetimepicker input-sm" size="16" maxlength="16" data-picker-locale="{{ app()->getLocale() }}" data-picker-format="Y-MM-DD HH:mm" value="{{ $singleDueDate ? \App\Support\Ui\TicketUi::dateTime($singleDueDate) : '' }}"><i class="fa fa-calendar fa-xlg datetimepicker" ></i>
@elseif ($definition['field'] === 'tags')
<input type="hidden" id="tag_separator" value="," />
<input type="text" name="tag_string" id="tag_string" class="input-sm" size="40" value="" />
<select class="input-sm" name="tag_select" id="tag_select" data-ui-search="false"><option value="0">{{ __('Etichette esistenti') }}</option>@foreach (\App\Models\Tag::query()->orderBy('name')->get() as $tag)<option value="{{ $tag->id }}">{{ $tag->name }}</option>@endforeach</select>
@else
@php($fieldName = match ($definition['field']) { 'version_id', 'fixed_in_version_id', 'target_version_id' => $definition['field'], 'view_state' => 'view_state', default => $definition['field'] })
<select name="{{ $fieldName }}" class="input-sm" required>
@foreach ($choices as $value => $label)
<option value="{{ $value }}" @selected(($action === 'RESOLVE' && (int) $value === 20) || ($action === 'UP_PRIOR' && (int) $value === 30) || ($action === 'VIEW_STATUS' && (int) $value === 50))>{{ $label }}</option>
@endforeach
</select>
@endif
					</td>
				</tr>
@if ($action === 'RESOLVE' && $fixedVersions !== [])
				<tr>
					<th class="category">
						<label for="fixed_in_version_id">{{ __('Risolta nella versione') }}</label>
					</th>
					<td>
						<select id="fixed_in_version_id" name="fixed_in_version_id" class="input-sm">
							<option value=""></option>@foreach ($fixedVersions as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
						</select>
					</td>
				</tr>
@endif
@else
				<tr>
					<th class="category" colspan="2">
						{{ __($definition['question']) }}
					</th>
				</tr>
@endif
@if ($definition['note'])
				<tr>
					<th class="category">
						<label for="bugnote_text">{{ __('Inserisci nota') }}</label>
					</th>
					<td>
						<textarea name="bugnote_text" id="bugnote_text" class="form-control"
								  cols="80" rows="7"
								  maxlength="65535"
						></textarea>
					</td>
				</tr>
@if ($canPrivateNote)
				<tr>
					<th class="category">
						{{ __('Visibilità') }}
					</th>
					<td>
						<input type="checkbox" class="ace" id="view_status" name="private" value="1" />
						<label for="view_status" class="lbl padding-6">{{ __('privato') }}</label>
					</td>
				</tr>
@endif
@endif
		<tr class="spacer"></tr>
		<tr><th class="category" colspan="2">{{ __('Anomalie selezionate') }}</th></tr>
@foreach ($tickets as $ticket)
<tr> <td><i class="fa fa-square fa-status-box status-{{ $ticket->status_id }}-fg" ></i> <a href="{{ route('tickets.show', $ticket) }}" title="[{{ $ticket->status->label() }}] {{ $ticket->summary }}">{{ $ticket->displayId() }}</a></td> <td>{{ $ticket->summary }}</td> </tr>
@endforeach
		<tr class="spacer"></tr>
			</tbody>
		</table>
		</div>
		</div>
		<div class="widget-toolbox padding-8 clearfix">
			<input type="submit" class="btn btn-primary btn-white btn-round" value="{{ __($definition['button']) }}" />
		</div>
		</div>
		</div>
	</form>
</div>
</div>
@endsection
