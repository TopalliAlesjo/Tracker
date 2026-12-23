{{-- Notifiche in app (campanella). --}}
@extends('layouts.app')

@section('content')
<div class="col-md-12 col-xs-12">
<div class="space-10"></div>
<div class="widget-box widget-color-blue2">
	<div class="widget-header widget-header-small">
		<h4 class="widget-title lighter"><i class="fa fa-bell ace-icon"></i> {{ __('Notifiche') }}</h4>
	</div>
	<div class="widget-body">
		<div class="widget-toolbox padding-8 clearfix">
			<form method="post" action="{{ route('notifications.read-all') }}" class="form-inline">@csrf<input type="submit" class="btn btn-primary btn-sm btn-white btn-round" value="{{ __('Segna tutte come lette') }}"></form>
		</div>
		<div class="widget-main no-padding"><div class="table-responsive">
		<table class="table table-striped table-bordered table-condensed table-hover">
			<thead><tr><th>{{ __('Quando') }}</th><th>{{ __('Anomalia') }}</th><th>{{ __('Cosa è successo') }}</th></tr></thead>
			<tbody>
@forelse ($notifications as $notification)
				<tr @class(['bold' => $notification->read_at === null])>
					<td class="nowrap">{{ \App\Support\Ui\TicketUi::dateTime($notification->created_at) }}</td>
					<td><a href="{{ route('notifications.open', $notification->id) }}">{{ $notification->data['ticket'] ?? '' }}</a></td>
					<td>{{ $notification->data['text'] ?? '' }}</td>
				</tr>
@empty
				<tr><td colspan="3">{{ __('Nessuna notifica.') }}</td></tr>
@endforelse
			</tbody>
		</table>
		</div></div>
	</div>
</div>
</div>
@endsection
