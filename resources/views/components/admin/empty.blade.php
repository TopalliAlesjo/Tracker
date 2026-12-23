{{-- Elenco vuoto: spiega a cosa serve la pagina e propone il primo passo. --}}
@props(['icon' => 'fa-inbox', 'title'])
<div {{ $attributes->class('adm-empty') }}>
	<i class="fa {{ $icon }}" aria-hidden="true"></i>
	<strong>{{ $title }}</strong>
	<div>{{ $slot }}</div>
@isset($actions)
	<div class="adm-actions">{{ $actions }}</div>
@endisset
</div>
