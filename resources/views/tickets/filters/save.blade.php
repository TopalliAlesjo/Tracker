{{-- query_store_page.php --}}
@extends('layouts.app')

@section('content')
<div class="col-md-12 col-xs-12">
<div id="save-filter" class="widget-box widget-color-blue2">
<div class="widget-header widget-header-small">
	<h4 class="widget-title lighter">
		<i class="fa fa-filter ace-icon" ></i>		{{ __('Memorizza filtro corrente') }}	</h4>
</div>
@foreach ($existing as $saved)
{{ __('Questo filtro sembra sia già presente. (:saved)', ['saved' => $saved->name]) }}<br />
@endforeach
<div class="widget-body">
	<div class="widget-main center">
<form method="post" action="{{ route('tickets.filters.store') }}" class="form-inline">
@csrf
@if ($temporary)<input type="hidden" name="filter" value="{{ $temporary }}" />@endif
<div class="space-10"></div>
<div class="ui-control-row">
<label for="query_name" class="bold inline"> {{ __('Nome filtro:') }} </label>
<input type="text" id="query_name" name="query_name" class="input-sm" value="{{ old('query_name') }}" />
</div>
<div class="space-10"></div>
@if ($canShare)
	<div class="checkbox">
		<label>
			<input type="checkbox" class="ace" name="is_public" value="on" />
			<span class="lbl padding-6">{{ __('Rendi pubblica') }}</span>
		</label>
	</div>
	&#160;&#160;&#160;&#160;
@endif
<div class="checkbox">
	<label>
		<input type="checkbox" class="ace" name="all_projects" value="on" @checked($allProjects) />
		<span class="lbl padding-6">{{ __('Tutti i progetti') }}</span>
	</label>
</div>
<div class="space-10"></div>
	<input type="submit" class="btn btn-primary btn-white btn-round" value="{{ __('Memorizza filtro corrente') }}" />
</form>
<div class="space-10"></div>
<form action="{{ route('tickets.index') }}">
@if ($temporary)<input type="hidden" name="filter" value="{{ $temporary }}" />@endif
<input type="submit" class="btn btn-primary btn-white btn-round" value="{{ __('Indietro') }}" />
</form>
</div>
</div>
</div>
</div>
@endsection
