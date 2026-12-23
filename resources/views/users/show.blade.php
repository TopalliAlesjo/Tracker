{{-- view_user_page.php --}}
@extends('layouts.app')

@section('content')
<div class="col-md-12 col-xs-12">
<div class="space-10"></div>
<div class="widget-box widget-color-blue2">
	<div class="widget-header widget-header-small">
		<h4 class="widget-title lighter">
			<i class="fa fa-user ace-icon" ></i>			{{ __('Informazioni utente') }}		</h4>
	</div>
	<div class="widget-body">
		<div class="widget-main no-padding">
			<div class="table-responsive">
				<table class="table table-bordered table-condensed table-striped">
	<tr>
		<th class="category">{{ __('Nome utente') }}</th>
		<td>{{ $shown->username }}</td>
	</tr>
@if ($showEmail)
	<tr>
		<th class="category">Email</th>
		<td><a href="mailto:{{ $shown->email }}">{{ $shown->email }}</a></td>
	</tr>
@endif
	<tr>
		<th class="category">{{ __('Nome vero') }}</th>
		<td>{{ $shown->name }}</td>
	</tr>
	<tr>
		<th class="category">{{ __('Livello di accesso') }}</th>
		<td>{{ $role }}</td>
	</tr>
				</table>
			</div>
		</div>
		@if ($canManage)
		<div class="widget-toolbox padding-8 clearfix">
			<a class="btn btn-primary btn-white btn-round btn-sm" href="{{ route('admin.users.edit', $shown) }}">{{ __('Gestisci utente') }}</a>
		</div>
		@endif
	</div>
</div>
</div>
@endsection
