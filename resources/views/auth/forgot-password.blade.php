{{-- lost_pwd_page.php --}}
@extends('layouts.guest', ['title' => __('Reimposta password')])

@section('content')
@component('partials.login-box', ['heading' => __('Reimposta password'), 'icon' => 'fa-key'])
	<form id="lost-password-form" method="post" action="{{ route('password.email') }}">
		<fieldset>
			@csrf
				<label for="username" class="block clearfix">
				<span class="block input-icon input-icon-right">
					<input id="username" name="username" type="text"
						placeholder="{{ __('Nome utente') }}"
                        value="{{ old('username', request('username')) }}"
                        size="32" maxlength="191" class="form-control {{ request('username') ? '' : 'autofocus' }}">
					<i class="fa fa-user ace-icon" ></i>				</span>
				</label>
				<label for="email-field" class="block clearfix">
				<span class="block input-icon input-icon-right">
					<input id="email-field" name="email" type="text"
						   placeholder="Email" value="{{ old('email') }}"
						   size="32" maxlength="64" class="form-control {{ request('username') ? 'autofocus' : '' }}">
					<i class="fa fa-envelope ace-icon" ></i>				</span>
				</label>
				<div class="space-10"></div>
				{{ __('Per reimpostare la password di accesso dimenticata, occorre fornire il tuo nome utente e l\'indirizzo email associato con quell\'account (deve essere quello correntemente in uso).') }}<br /><br />{{ __('Se i dati indicati corrispondono ad un account valido, ti verrà inviato via email un indirizzo URL speciale che contiene un codice di convalida per il tuo account. Visitando quel indirizzo potrai cambiare la tua password di accesso al sito.') }}
				<div class="space-10"></div>
				<input type="submit" class="width-40 pull-right btn btn-success btn-inverse bigger-110"  value="{{ __('Invia') }}" />
		</fieldset>
	</form>
	<div class="toolbar center">
		<a class="back-to-login-link pull-left" href="{{ route('login') }}">{{ __('Accedi') }}</a>
		<div class="clearfix"></div>
	</div>
@endcomponent
@endsection
