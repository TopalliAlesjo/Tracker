{{-- Account → Testi predefiniti per le note. --}}
@extends('layouts.app')

@section('content')
<div class="col-md-12 col-xs-12">
@include('account.tabs', ['active' => 'templates'])
<div class="space-10"></div>
<div class="widget-box widget-color-blue2">
	<div class="widget-header widget-header-small"><h4 class="widget-title lighter"><i class="fa fa-paste ace-icon"></i> {{ __('Testi predefiniti') }}</h4></div>
	<div class="widget-body"><div class="widget-main no-padding"><div class="table-responsive">
	<table class="table table-striped table-bordered table-condensed table-hover">
		<thead><tr><th>{{ __('Nome') }}</th><th>{{ __('Testo') }}</th><th>{{ __('Progetto') }}</th><th>{{ __('Condiviso') }}</th><th class="center">{{ __('Azioni') }}</th></tr></thead>
		<tbody>
@forelse ($templates as $template)
			<tr>
				<td>{{ $template->name }}</td>
				<td>{{ \Illuminate\Support\Str::limit($template->body, 120) }}</td>
				<td>{{ $template->project->name ?? __('Tutti i progetti') }}</td>
				<td>{{ $template->user_id === null ? __('Sì') : 'No' }}</td>
				<td class="center">@if ($template->user_id === $user->id || ($template->user_id === null && $canShare))<form method="post" action="{{ route('account.note-templates.destroy', $template) }}" data-confirm="{{ __('Eliminare «:template»?', ['template' => $template->name]) }}">@csrf @method('DELETE')<button type="submit" class="btn btn-primary btn-xs btn-white btn-round">{{ __('Cancella') }}</button></form>@endif</td>
			</tr>
@empty
			<tr><td colspan="5">{{ __('Nessun testo predefinito.') }}</td></tr>
@endforelse
		</tbody>
	</table>
	</div></div></div>
</div>
<div class="space-10"></div>
<form method="post" action="{{ route('account.note-templates.store') }}">
@csrf
<div class="widget-box widget-color-blue2">
	<div class="widget-header widget-header-small"><h4 class="widget-title lighter"><i class="fa fa-plus ace-icon"></i> {{ __('Nuovo testo predefinito') }}</h4></div>
	<div class="widget-body"><div class="widget-main no-padding">
	<table class="table table-bordered table-condensed table-striped">
		<tr><td class="category width-30"><span class="required">*</span> <label for="tpl-name">{{ __('Nome') }}</label></td><td><input id="tpl-name" name="name" type="text" class="input-sm" size="40" maxlength="100" value="{{ old('name') }}" required>@error('name')<span class="field-error">{{ $message }}</span>@enderror</td></tr>
		<tr><td class="category"><span class="required">*</span> <label for="tpl-body">{{ __('Testo') }}</label></td><td><textarea id="tpl-body" name="body" class="form-control" rows="6" maxlength="65535" required>{{ old('body') }}</textarea>@error('body')<span class="field-error">{{ $message }}</span>@enderror</td></tr>
		<tr><td class="category"><label for="tpl-project">{{ __('Progetto') }}</label></td><td><select id="tpl-project" name="project_id" class="input-sm"><option value="">{{ __('Tutti i progetti') }}</option>@foreach ($projects as $project)<option value="{{ $project->id }}">{{ $project->name }}</option>@endforeach</select></td></tr>
@if ($canShare)
		<tr><td class="category">{{ __('Condiviso') }}</td><td><label><input type="checkbox" class="ace" name="shared" value="1"><span class="lbl padding-6">{{ __('visibile a tutti') }}</span></label></td></tr>
@endif
	</table>
	</div>
	<div class="widget-toolbox padding-8 clearfix"><input type="submit" class="btn btn-primary btn-white btn-round" value="{{ __('Salva testo predefinito') }}"></div>
	</div>
</div>
</form>
</div>
@endsection
