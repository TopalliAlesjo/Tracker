{{-- login_page.php: primo passo, nome utente. --}}
@extends('layouts.guest', ['title' => __('Accedi')])

@section('content')
@component('partials.login-box', ['heading' => __('Accedi')])
	<form id="login-form" method="post" action="{{ route('login.password') }}">
		<fieldset>
			@csrf
			<label for="username" class="block clearfix">
				<span class="block input-icon input-icon-right">
					<input id="username" name="username" type="text" placeholder="{{ __('Nome utente') }}"
						   size="32" maxlength="191" value="{{ old('username', request('username')) }}"
						   class="form-control autofocus" autocomplete="username">
					<i class="fa fa-user ace-icon" ></i>				</span>
			</label>

			<div class="space-10"></div>

			<input type="submit" class="width-40 pull-right btn btn-success btn-inverse bigger-110" value="{{ __('Entra') }}" />
		</fieldset>
	</form>
@if (\App\Http\Controllers\Auth\SsoController::enabled())
	<div class="clearfix"></div>
	<div class="space-10"></div>
	<a class="btn btn-primary btn-block btn-white btn-round" href="{{ route('login.sso') }}"><i class="fa fa-key ace-icon"></i> {{ __(config('tracker.sso.label') ?: 'Accedi con l\'account aziendale') }}</a>
@endif
@endcomponent
@endsection
