{{-- layout_login_page_begin() / layout_login_page_end() del vecchio tracker. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-palette="{{ \App\Support\Ui\Appearance::palette() }}" data-cookie-path="/">
<head>
    @include('layouts.head', ['login' => true])
</head>
<body class="login-layout light-login"><button type="button" class="theme-toggle" aria-label="{{ __('Cambia tema') }}" title="{{ __('Cambia tema') }}"><i class="fa fa-moon-o" aria-hidden="true"></i><span class="sr-only">{{ __('Cambia tema') }}</span></button><div class="main-container" id="main-container">
<div class="main-content">
<div class="row">
{{ $slot ?? '' }}
@yield('content')
</div>
</div>
<a class="btn-scroll-up btn btn-sm btn-inverse display" id="btn-scroll-up" href="#">
<i class="fa fa-angle-double-up ace-icon icon-only bigger-110" ></i>
</a>
</div>
@include('layouts.scripts')
</body>
</html>
