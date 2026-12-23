{{--
    Cornice di ogni pagina di Gestisci: menu, titolo, spiegazione in una frase, azione principale.
    <x-admin.page active="users" title="Utenti" description="…"> <x-slot:actions>…</x-slot:actions> … </x-admin.page>
    back = [url, testo]: collegamento per tornare all'elenco.
--}}
@props(['active', 'title', 'description' => null, 'back' => null])
<div {{ $attributes->class('col-xs-12 adm') }}>
@include('manage.tabs', ['active' => $active])
<header class="adm-head">
	<div class="adm-head-text">
@if ($back)
		<a class="adm-back" href="{{ $back[0] }}"><i class="fa fa-arrow-left" aria-hidden="true"></i> {{ $back[1] }}</a>
@endif
		<h1>{{ $title }}</h1>
@if ($description)
		<p>{{ $description }}</p>
@endif
	</div>
@isset($actions)
	<div class="adm-actions">{{ $actions }}</div>
@endisset
</header>
{{ $slot }}
</div>
