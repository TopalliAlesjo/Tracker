{{-- bug_report_page.php (modulo compattato della versione personale). --}}
@extends('layouts.app')

@php
    use App\Support\Fields;
    use App\Support\Ui\TicketUi;
    $value = fn (string $field, $default = null) => old($field, $source?->getAttribute($field) ?? $default);
    $maxBytes = (int) config('tracker.fields.attachment_max_kb', 10240) * 1024;
    $tab = 1;
@endphp

@section('content')
<div class="col-md-12 col-xs-12">
<form id="report_bug_form"
	method="post" enctype="multipart/form-data" action="{{ route('tickets.store') }}"
	data-report-draft="tracker:draft:report:{{ auth()->id() }}:{{ $project->id }}">
@csrf
<input type="hidden" name="project_id" value="{{ $project->id }}" />
<div class="widget-box widget-color-blue2">
	<div class="widget-header widget-header-small">
		<h4 class="widget-title lighter">
				<i class="fa fa-edit ace-icon" ></i>				{{ __('Inserisci dettagli anomalia') }}		</h4>
	</div>
<div class="widget-body dz-clickable">
<div class="widget-main no-padding">
<div class="table-responsive">
<table class="table table-bordered table-condensed report-form-table" role="presentation">
<tbody class="report-plugin-fields">
</tbody>
<tbody class="report-metadata">
	<tr>
		<th class="category width-30">
			@if ($categories->isNotEmpty())<span class="required">*</span>@endif				<label for="category_id">
				{{ __('Categoria') }}			</label>
		</th>
		<td>
						<select id="category_id" name="category_id" class="autofocus input-sm" tabindex="{{ $tab++ }}" @required($categories->isNotEmpty())>
				<option value="" disabled hidden @selected($value('category_id') === null)>{{ __('(seleziona)') }}</option>
@foreach ($categories as $category)<option value="{{ $category->id }}" @selected($value('category_id') == $category->id)>{{ $category->fullName($project->id) }}</option>
@endforeach
			</select>
		</td>
	</tr>
	<tr>
		<th class="category">
			<label for="reproducibility">{{ __('Riproducibilità') }}</label>
		</th>
		<td>
			<select tabindex="{{ $tab++ }}" id="reproducibility" name="reproducibility" class="input-sm">
				@foreach (\App\Support\Fields::labels('reproducibilities') as $key => $label)<option value="{{ $key }}" @selected($value('reproducibility', config('tracker.fields.default_reproducibility')) == $key)>{{ $label }}</option>@endforeach			</select>
		</td>
	</tr>
	<tr>
		<th class="category">
			<label for="severity">{{ __('Gravità') }}</label>
		</th>
		<td>
			<select tabindex="{{ $tab++ }}" id="severity" name="severity" class="input-sm">
				@foreach (Fields::severities() as $key => $label)<option value="{{ $key }}" @selected($value('severity', config('tracker.fields.default_severity')) == $key)>{{ $label }}</option>@endforeach			</select>
		</td>
	</tr>
	<tr>
		<th class="category">
			<label for="priority">{{ __('Priorità') }}</label>
		</th>
		<td>
			<select tabindex="{{ $tab++ }}" id="priority" name="priority" class="input-sm">
				@foreach (Fields::priorities() as $key => $label)<option value="{{ $key }}" @selected($value('priority', config('tracker.fields.default_priority')) == $key)>{{ $label }}</option>@endforeach			</select>
		</td>
	</tr>
@if ($canDueDate)
	<tr>
		<th class="category">
			<label for="due_date">{{ __('Data di scadenza') }}</label>
		</th>
		<td>
			<input type="text" id="due_date" name="due_date" class="datetimepicker input-sm" size="20" maxlength="20" data-picker-locale="{{ app()->getLocale() }}" data-picker-format="Y-MM-DD HH:mm" tabindex="{{ $tab++ }}" value="{{ old('due_date') }}"><i class="fa fa-calendar fa-xlg datetimepicker" ></i>		</td>
	</tr>
@endif
@if ($versions->isNotEmpty())
	<tr>
		<th class="category">
			<label for="product_version">{{ __('Versione del prodotto') }}</label>
		</th>
		<td>
			<select tabindex="{{ $tab++ }}" id="product_version" name="product_version" class="input-sm">
				<option value="">&nbsp;</option>@foreach ($versions->filter(fn ($v) => $v->is_released || \App\Support\Projects\ProjectPermissions::can(auth()->user(), $project, 'tickets.report')) as $version)<option value="{{ $version->id }}" @selected(old('product_version', $source?->version_id ?? $restrictedVersion) == $version->id)>{{ $version->name }}</option>@endforeach			</select>
		</td>
	</tr>
@endif
@if ($assignees->isNotEmpty())
	<tr>
		<th class="category">
			<label for="handler_id">{{ __('Assegna a') }}</label>
		</th>
		<td>
			<select tabindex="{{ $tab++ }}" id="handler_id" name="handler_id" class="input-sm">
				<option value="0" selected="selected">&nbsp;</option>
				@foreach ($assignees as $assignee)<option value="{{ $assignee->id }}" @selected(old('handler_id', $source?->handler_id) == $assignee->id)>{{ TicketUi::userOption($assignee) }}</option>@endforeach			</select>
		</td>
	</tr>
@endif
@if ($canTarget && $versions->where('is_released', false)->isNotEmpty())
	<tr>
		<th class="category">
			<label for="target_version">{{ __('Assegnata alla versione') }}</label>
		</th>
		<td>
			<select tabindex="{{ $tab++ }}" id="target_version" name="target_version" class="input-sm">
				<option value="">&nbsp;</option>@foreach ($versions->where('is_released', false) as $version)<option value="{{ $version->id }}" @selected(old('target_version', $source?->target_version_id) == $version->id)>{{ $version->name }}</option>@endforeach			</select>
		</td>
	</tr>
@endif
</tbody>
<tbody class="report-plugin-fields">
</tbody>
<tbody class="report-details">
	<tr>
		<th class="category">
			<span class="required">*</span>
			<label for="summary">{{ __('Riassunto') }}</label>
		</th>
		<td>
			<input tabindex="{{ $tab++ }}" type="text" id="summary" name="summary" size="105" maxlength="128" value="{{ $value('summary') }}" required />
			<div id="similar-tickets" class="similar-tickets" data-url="{{ route('tickets.similar') }}" data-project="{{ $project->id }}" hidden>
				<div class="small bold">{{ __('Anomalie simili già presenti: controlla che non sia un duplicato.') }}</div>
				<ul class="no-margin"></ul>
			</div>
		</td>
	</tr>
	<tr>
		<th class="category">
			<span class="required">*</span>
			<label for="description">{{ __('Descrizione') }}</label>
		</th>
		<td>
			<x-mention-textarea id="description" name="description" required class="form-control" tabindex="{{ $tab++ }}" cols="80" rows="6" maxlength="65535" :project="$project->id" toolbar :uploads="$canUpload">{{ $value('description') }}</x-mention-textarea>
		</td>
	</tr>
		<tr class="report-half">
			<th class="category">
				<label for="steps_to_reproduce">{{ __('Passaggi per riprodurre l\'anomalia') }}</label>
			</th>
			<td>
				<textarea id="steps_to_reproduce" name="steps_to_reproduce"
						class="form-control" tabindex="{{ $tab++ }}"				cols="80" rows="4"
						maxlength="65535"
				>{{ $value('steps_to_reproduce') }}</textarea>
			</td>
		</tr>
	<tr class="report-half">
		<th class="category">
			<label for="additional_info">{{ __('Ulteriori informazioni') }}</label>
		</th>
		<td>
			<textarea id="additional_info" name="additional_info"
					class="form-control" tabindex="{{ $tab++ }}"			cols="80" rows="4"
					maxlength="65535"
			>{{ $value('additional_info') }}</textarea>
		</td>
	</tr>
@foreach ($customFields as $field)
	<tr>
		<th class="category">
			@if (\App\Support\CustomFields\CustomFields::required($field, 'report'))<span class="required">*</span> @endif<label for="custom_field_{{ $field->id }}">{{ $field->name }}</label>
		</th>
		<td>
			@include('tickets.partials.custom-field-input', ['field' => $field, 'value' => $customValues[$field->id] ?? $field->default_value, 'context' => 'report'])
		</td>
	</tr>
@endforeach
@if ($canTags)
	<tr>
		<th class="category">
			<label for="tag_string">{{ __('Assegna etichette') }}</label>
		</th>
		<td>
				<label class="inline small">
		{{ __('(Separa con ",")') }}	</label>
	<input type="hidden" id="tag_separator" value="," />
	<input type="text" name="tag_string" id="tag_string"
			class="input-sm" size="40" tabindex="{{ $tab++ }}"			value="{{ old('tag_string', $source?->tags->pluck('name')->implode(',')) }}" />
	<select class="input-sm" tabindex="{{ $tab++ }}" name="tag_select" id="tag_select" data-ui-search="false">
		<option value="0">{{ __('Etichette esistenti') }}</option>@foreach ($tags as $tag)<option value="{{ $tag->id }}" title="{{ $tag->description }}">{{ $tag->name }}</option>@endforeach	</select>
		</td>
	</tr>
@endif
@if ($canUpload)
	<tr>
		<th class="category">
			<label for="ufile[]">{{ __('Carica file') }}</label>
			<br />
			<span class="small" title="{{ __('Dimensione massima: :maxBytes byte', ['maxBytes' => \App\Support\Locales::number($maxBytes)]) }}">{{ __('Dimensione massima: :maxBytes KiB', ['maxBytes' => \App\Support\Locales::number($maxBytes / 1024)]) }}</span>		</th>
		<td>
			@include('tickets.partials.dropzone', ['tabindex' => $tab++])
		</td>
	</tr>
@endif
	<tr>
		<th class="category">
			{{ __('Visibilità') }}		</th>
		<td>
			<label>
				<input tabindex="{{ $tab++ }}" type="radio" class="ace" name="view_state" value="10" @checked((int) old('view_state', $source ? ($source->is_private ? 50 : 10) : (config('tracker.fields.private_by_default') ? 50 : 10)) === 10) />
				<span class="lbl padding-6">{{ __('pubblico') }}</span>
			</label>
			&#160;&#160;&#160;&#160;
			<label>
				<input tabindex="{{ $tab++ }}" type="radio" class="ace" name="view_state" value="50" @checked((int) old('view_state', $source ? ($source->is_private ? 50 : 10) : (config('tracker.fields.private_by_default') ? 50 : 10)) === 50) />
				<span class="lbl padding-6">{{ __('privato') }}</span>
			</label>
		</td>
	</tr>
	<tr>
		<th class="category">
			{{ __('Rimani sul report') }}		</th>
		<td>
			<label>
				<input tabindex="{{ $tab++ }}" type="checkbox" class="ace" id="report_stay" name="report_stay" value="1" @checked(old('report_stay')) />
				<span class="lbl padding-6">{{ __('attiva per notificare più anomalie') }}</span>
			</label>
		</td>
	</tr>
</tbody>
</table>
</div>
</div>
<div class="widget-toolbox padding-8 clearfix">
	<span class="required pull-right"> {{ __('* obbligatorio') }}</span>
	<input tabindex="{{ $tab++ }}" type="submit" class="btn btn-primary btn-white btn-round" value="{{ __('Invia anomalia') }}" />
</div>
</div>
</div>
</form>
</div>
@endsection
