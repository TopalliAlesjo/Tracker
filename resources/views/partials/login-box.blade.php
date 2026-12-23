{{-- Contenitore delle pagine di accesso (login_page.php, login_password_page.php, …). --}}
<div class="col-md-offset-3 col-md-6 col-sm-10 col-sm-offset-1">
	<div class="login-container">
		<div class="space-12 hidden-480"></div>
			<div class="login-logo">
		<img class="logo-on-light" src="{{ asset('images/tracker.svg') }}" alt="" width="112" height="112">
		<img class="logo-on-dark" src="{{ asset('images/tracker-light.svg') }}" alt="" width="112" height="112">
		<span class="login-name">{{ config('app.name') }}</span>
	</div>
			<div class="space-24 hidden-480"></div>
@if (isset($errors) && $errors->any())
<div class="alert alert-danger">@foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>
@endif
@if (session('status'))
<div class="alert alert-success"><p>{{ session('status') }}</p></div>
@endif
<div class="position-relative">
	<div class="signup-box visible widget-box no-border" id="login-box">
		<div class="widget-body">
			<div class="widget-main">
				<h4 class="header lighter bigger">
					<i class="fa {{ $icon ?? 'fa-sign-in' }} ace-icon" ></i>					{{ $heading }}				</h4>
				<div class="space-10"></div>
{{ $slot }}
</div>
		</div>
</div>
@guest
@include('partials.languages')
@endguest
</div>
</div>
</div>
