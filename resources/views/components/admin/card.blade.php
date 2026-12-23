{{-- Riquadro di Gestisci. flush: contenuto a filo (tabelle). Slot: actions (in testata), footer. --}}
@props(['title' => null, 'icon' => null, 'description' => null, 'flush' => false, 'count' => null])
<section {{ $attributes->class('adm-card') }}>
@if ($title !== null || isset($actions))
	<header class="adm-card-head">
		<div>
			<h2>@if ($icon)<i class="fa {{ $icon }}" aria-hidden="true"></i> @endif{{ $title }}@if ($count !== null) <span class="adm-count">{{ $count }}</span>@endif</h2>
@if ($description)
			<p>{{ $description }}</p>
@endif
		</div>
@isset($actions)
		<div class="adm-actions">{{ $actions }}</div>
@endisset
	</header>
@endif
	<div @class(['adm-card-body', 'is-flush' => $flush])>{{ $slot }}</div>
@isset($footer)
	<footer class="adm-card-foot">{{ $footer }}</footer>
@endisset
</section>
