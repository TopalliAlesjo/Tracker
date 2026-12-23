{{-- verify.php / account_update.php: scelta della nuova password dal link ricevuto. --}}
@extends('layouts.guest', ['title' => $invite ? __('Imposta la password') : __('Reimposta password')])

@section('content')
@component('partials.login-box', ['heading' => $invite ? __('Imposta la password') : __('Reimposta password'), 'icon' => 'fa-key'])
	<form id="reset-password-form" method="post" action="{{ route('password.update') }}">
		<fieldset>
			@csrf
			<input type="hidden" name="token" value="{{ $token }}">
			@if ($invite) <input type="hidden" name="invite" value="1"> @endif
			<label for="email" class="block clearfix">
				<span class="block input-icon input-icon-right">
					<input id="email" name="email" type="email" placeholder="Email" value="{{ old('email', $email) }}" class="form-control" autocomplete="username" required>
					<i class="fa fa-envelope ace-icon" ></i>				</span>
			</label>
			<label for="password" class="block clearfix">
				<span class="block input-icon input-icon-right">
					<input id="password" name="password" type="password" placeholder="{{ __('Nuova password') }}" class="form-control autofocus" autocomplete="new-password" required>
					<i class="fa fa-lock ace-icon" ></i>				</span>
			</label>
			<label for="password_confirmation" class="block clearfix">
				<span class="block input-icon input-icon-right">
					<input id="password_confirmation" name="password_confirmation" type="password" placeholder="{{ __('Conferma password') }}" class="form-control" autocomplete="new-password" required>
					<i class="fa fa-lock ace-icon" ></i>				</span>
			</label>
			<div class="space-10"></div>
			{{ __('Almeno 12 caratteri.') }}
			<div class="space-10"></div>
			<input type="submit" class="width-40 pull-right btn btn-success btn-inverse bigger-110" value="{{ $invite ? __('Imposta la password') : __('Reimposta password') }}" />
			<div class="clearfix"></div>
		</fieldset>
	</form>
@endcomponent
@endsection
