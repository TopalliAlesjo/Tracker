{{-- Riautenticazione (auth_reauthenticate_page del vecchio tracker). --}}
@extends('layouts.guest', ['title' => __('Autenticazione')])

@section('content')
<div class="col-md-offset-3 col-md-6 col-sm-10 col-sm-offset-1">
	<div class="login-container">
		<div class="space-12 hidden-480"></div>
			<div class="login-logo">
		<img class="logo-on-light" src="{{ asset('images/tracker.svg') }}" alt="" width="112" height="112">
		<img class="logo-on-dark" src="{{ asset('images/tracker-light.svg') }}" alt="" width="112" height="112">
		<span class="login-name">{{ config('app.name') }}</span>
	</div>
			<div class="space-24 hidden-480"></div>
<div class="alert alert-danger">@if ($errors->any())@foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach @else<p>{{ __('Stai visitando una pagina protetta, e la tua sessione è scaduta. Per continuare devi rifare l\'autenticazione.') }}</p>@endif</div>
<div class="position-relative">
	<div class="signup-box visible widget-box no-border" id="login-box">
		<div class="widget-body">
			<div class="widget-main">
				<h4 class="header lighter bigger">
					<i class="fa fa-sign-in ace-icon" ></i>					{{ __('Autenticazione') }}				</h4>
				<div class="space-10"></div>
	<form id="login-form" method="post" action="{{ route('password.confirm.store') }}">
		<fieldset>
			@csrf
			{{ __('Inserisci la password per \':username\'', ['username' => $username]) }}			<input hidden readonly type="text" name="username" class="hidden" tabindex="-1" value="{{ $username }}" id="hidden_username" autocomplete="username" />
			<label for="password" class="block clearfix">
				<span class="block input-icon input-icon-right">
					<input id="password" name="password" type="password" placeholder="{{ __('Password') }}"
							size="32" maxlength="1024"
							class="form-control autofocus" autocomplete="current-password">
					<i class="fa fa-lock ace-icon" ></i>				</span>
			</label>
			<div class="space-10"></div>
			<input type="submit" class="width-40 pull-right btn btn-success btn-inverse bigger-110" value="{{ __('Entra') }}" />
			<div class="clearfix"></div>
		</fieldset>
	</form>
</div>
</div>
</div>
</div>
</div>
</div>
@endsection
