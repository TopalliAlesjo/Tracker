{{-- Secondo passo dell'accesso con la verifica in due passaggi attiva. --}}
@extends('layouts.guest', ['title' => __('Accedi')])

@section('content')
@component('partials.login-box', ['heading' => __('Verifica in due passaggi')])
	<form id="two-factor-form" method="post" action="{{ route('login.two-factor.verify') }}">
		<fieldset>
			@csrf
			{{ __('Inserisci il codice di 6 cifre dell\'app di autenticazione, oppure un codice di recupero.') }}
			<label for="code" class="block clearfix">
				<span class="block input-icon input-icon-right">
					<input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" placeholder="{{ __('Codice') }}"
						   size="16" maxlength="32" class="form-control autofocus" required>
					<i class="fa fa-key ace-icon" ></i>				</span>
			</label>
			<div class="space-10"></div>
			<input type="submit" class="width-40 pull-right btn btn-success btn-inverse bigger-110" value="{{ __('Verifica') }}" />
			<div class="clearfix"></div>
			<div class="toolbar center">
				<a class="back-to-login-link pull-left" href="{{ route('login') }}">{{ __('Torna all\'accesso') }}</a>
				<div class="clearfix"></div>
			</div>
		</fieldset>
	</form>
@endcomponent
@endsection
