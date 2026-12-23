{{-- login_password_page.php: secondo passo, password. --}}
@extends('layouts.guest', ['title' => __('Accedi')])

@section('content')
@component('partials.login-box', ['heading' => __('Accedi')])
	<form id="login-form" method="post" action="{{ route('login.store') }}">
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
							<div class="clearfix">
					<label for="remember-login" class="inline">
						<input id="remember-login" type="checkbox" name="perm_login" class="ace" value="1" />
						<span class="lbl padding-6">{{ __('Mantienimi collegata/o') }}</span>
					</label>
				</div>
										<div class="clearfix">
					<label for="secure-session" class="inline">
						<input id="secure-session" type="checkbox" name="secure_session" class="ace" value="1" checked="checked"  />
						<span class="lbl padding-6">{{ __('Consenti l\'uso della sessione solo da questo indirizzo IP.') }}</span>
					</label>
				</div>
			<div class="space-10"></div>
			<input type="submit" class="width-40 pull-right btn btn-success btn-inverse bigger-110" value="{{ __('Entra') }}" />
			<div class="clearfix"></div>
			@if (config('tracker.users.password_reset', true))
			<div class="toolbar center">
				<a class="back-to-login-link pull-left" href="{{ route('password.request', ['username' => $username]) }}">{{ __('Hai dimenticato la password?') }}</a>
				<div class="clearfix"></div>
			</div>
			@endif
		</fieldset>
	</form>
@endcomponent
@endsection
