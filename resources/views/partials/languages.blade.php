{{-- Scelta della lingua prima di entrare, accanto al pulsante del tema. Chi è entrato la cambia da Preferenze. --}}
@php($languages = \App\Support\Locales::all())
<details class="language-menu noprint">
	<summary aria-label="{{ __('Lingua') }}: {{ $languages[app()->getLocale()] ?? '' }}"><i class="fa fa-globe" aria-hidden="true"></i><span>{{ $languages[app()->getLocale()] ?? '' }}</span><i class="fa fa-angle-down" aria-hidden="true"></i></summary>
	<ul>
@foreach ($languages as $code => $language)
		<li><a href="{{ route('language', $code) }}" lang="{{ $code }}" @if ($code === app()->getLocale()) aria-current="true" @endif>{{ $language }}@if ($code === app()->getLocale())<i class="fa fa-check" aria-hidden="true"></i>@endif</a></li>
@endforeach
	</ul>
</details>
