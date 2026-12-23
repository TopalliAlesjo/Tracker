{{-- manage_filter_page.php --}}
@extends('layouts.app')

@section('content')
<div class="col-md-12 col-xs-12">
<div class="space-10"></div>
<div class="widget-box widget-color-blue2">
	<div class="widget-header widget-header-small">
		<h4 class="widget-title lighter">
			<i class="fa fa-filter ace-icon" ></i>			{{ __('Gestione filtri') }}		</h4>
	</div>
	<div class="widget-body">
	<div class="widget-main no-padding">
	<div class="table-responsive">
	<table class="table table-striped table-bordered table-condensed table-hover">
	<thead>
		<tr>
			<th>{{ __('Nome filtro') }}</th>
			<th>{{ __('Progetto') }}</th>
			<th>{{ __('pubblico') }}</th>
			<th>{{ __('Proprietario') }}</th>
			<th>{{ __('Azioni') }}</th>
		</tr>
	</thead>
	<tbody>
@foreach ($filters as $saved)
	<tr>
		<td>{{ $saved->name }}</td>
		<td>{{ $saved->project_id ? ($projects[$saved->project_id] ?? '') : __('Tutti i progetti') }}</td>
		<td class="center">{{ $saved->is_public ? __('Sì') : 'No' }}</td>
		<td>{{ \App\Support\Ui\TicketUi::userLink($saved->user) }}</td>
		<td>
			<div class="pull-left"><form method="get" action="{{ route('tickets.filter') }}" class="form-inline inline single-button-form"><input type="hidden" name="type" value="3" /><input type="hidden" name="source_query_id" value="{{ $saved->id }}" /><button type="submit" class="btn btn-primary btn-xs btn-white btn-round">{{ __('Applica') }}</button></form></div>
			@if (\App\Http\Controllers\TicketListController::canDelete($user, $saved))
			<div class="pull-left"><form method="post" action="{{ route('tickets.filters.destroy', $saved) }}" class="form-inline inline single-button-form" data-confirm="{{ __('Vuoi davvero eliminare il filtro «:saved»?', ['saved' => $saved->name]) }}">@csrf @method('DELETE')<button type="submit" class="btn btn-primary btn-xs btn-white btn-round">{{ __('Cancella') }}</button></form></div>
			@endif
		</td>
	</tr>
@endforeach
	</tbody>
	</table>
	</div>
	</div>
	</div>
</div>
</div>
@endsection
