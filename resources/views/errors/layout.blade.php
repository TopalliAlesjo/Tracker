{{-- Pagine d'errore: niente database né sessione, così funzionano anche quando qualcosa è guasto. --}}
@php($v = fn (string $path) => asset($path).'?v='.@filemtime(public_path($path)))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" href="{{ asset('images/tracker-icon.svg') }}" type="image/svg+xml">
<meta name="robots" content="noindex">
<title>{{ $code }} — {{ config('app.name') }}</title>
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" src="{{ $v('ui/js/theme-init.js') }}"></script>
<link rel="stylesheet" href="{{ $v('ui/css/bootstrap-3.4.1.min.css') }}">
<link rel="stylesheet" href="{{ $v('ui/css/font-awesome-4.7.0.min.css') }}">
<link rel="stylesheet" href="{{ $v('ui/css/ace.min.css') }}">
@foreach (['tokens', 'palettes', 'layout', 'components'] as $module)
<link rel="stylesheet" href="{{ $v('ui/css/modern/'.$module.'.css') }}">
@endforeach
<link rel="stylesheet" href="{{ $v('css/tracker.css') }}">
</head>
<body class="login-layout">
<main class="error-page">
	<img class="logo-on-light" src="{{ asset('images/tracker.svg') }}" alt="{{ config('app.name') }}" width="112" height="112">
	<img class="logo-on-dark" src="{{ asset('images/tracker-light.svg') }}" alt="{{ config('app.name') }}" width="112" height="112">
	<p class="error-code">{{ $code }}</p>
	<h1>{{ $title }}</h1>
	<p>{{ $text }}</p>
	<p class="error-actions">
		<a class="btn btn-primary btn-white btn-round" href="{{ url('/') }}"><i class="fa fa-home"></i> {{ __('Riepilogo personale') }}</a>
@if ($back = \App\Support\Ui\ErrorPages::back())
		<a class="btn btn-primary btn-white btn-round" href="{{ $back }}"><i class="fa fa-arrow-left"></i> {{ __('Indietro') }}</a>
@endif
	</p>
</main>
</body>
</html>
