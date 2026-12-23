{{-- Account → Verifica in due passaggi (TOTP). --}}
@extends('layouts.app')

@section('content')
<div class="col-md-12 col-xs-12">
@include('account.tabs', ['active' => 'two_factor'])
<div class="space-10"></div>
@if ($required && ! $user->hasTwoFactor())
<div class="alert alert-warning">{{ __('Per il tuo ruolo la verifica in due passaggi è obbligatoria: attivala per continuare.') }}</div>
@endif
<div class="widget-box widget-color-blue2">
	<div class="widget-header widget-header-small">
		<h4 class="widget-title lighter"><i class="fa fa-shield ace-icon"></i> {{ __('Verifica in due passaggi') }}</h4>
	</div>
	<div class="widget-body"><div class="widget-main">
@if ($recoveryCodes)
		<div class="alert alert-info">
			<strong>{{ __('Codici di recupero') }}</strong> {{ __('— ognuno vale una volta, se perdi il telefono. Salvali ora: non verranno più mostrati.') }}
			<pre class="no-margin">@foreach ($recoveryCodes as $code){{ $code }}
@endforeach</pre>
		</div>
@endif
@if ($user->hasTwoFactor())
		<p><i class="fa fa-check green"></i> {{ __('Attiva dal :two_factor_confirmed_at. Codici di recupero rimasti: :two_factor_recovery_codes.', ['two_factor_confirmed_at' => \App\Support\Ui\TicketUi::dateTime($user->two_factor_confirmed_at), 'two_factor_recovery_codes' => count($user->two_factor_recovery_codes ?? [])]) }}</p>
@unless ($required)
		<form method="post" action="{{ route('account.two-factor.disable') }}" class="form-inline" data-confirm="{{ __('Disattivare la verifica in due passaggi?') }}">
			@csrf @method('DELETE')
			<label for="tf-password">{{ __('Password attuale') }}</label>
			<input id="tf-password" type="password" name="password" class="input-sm" autocomplete="current-password" required>
			<input type="submit" class="btn btn-danger btn-sm btn-white btn-round" value="{{ __('Disattiva') }}">
			@error('password')<span class="field-error">{{ $message }}</span>@enderror
		</form>
@endunless
@else
		<ol>
			<li>{{ __('Apri un\'app di autenticazione (Google Authenticator, Microsoft Authenticator, 1Password…).') }}</li>
			<li>{{ __('Inquadra il codice QR, oppure inserisci a mano la chiave') }} <code>{{ chunk_split($secret, 4, ' ') }}</code>.</li>
			<li>{{ __('Scrivi qui il codice di 6 cifre che mostra l\'app.') }}</li>
		</ol>
		<div class="two-factor-qr">{!! $qr !!}</div>
		<form method="post" action="{{ route('account.two-factor.enable') }}" class="form-inline">
			@csrf
			<label for="tf-code">{{ __('Codice') }}</label>
			<input id="tf-code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="16" class="input-sm" required>
			<input type="submit" class="btn btn-primary btn-sm btn-white btn-round" value="{{ __('Attiva la verifica') }}">
			@error('code')<span class="field-error">{{ $message }}</span>@enderror
		</form>
@endif
	</div></div>
</div>
</div>
@endsection
