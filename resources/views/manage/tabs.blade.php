{{-- Menu di Gestisci: le pagine permesse, riunite per argomento. Il permesso può essere un elenco: ne basta uno. --}}
@php
    $groups = [
        '' => [
            ['overview', 'manage.view', 'manage', 'fa-th-large', __('Panoramica')],
        ],
        'Persone e progetti' => [
            ['users', 'users.manage', 'admin.users', 'fa-users', __('Utenti')],
            ['projects', 'projects.manage', 'admin.projects', 'fa-folder-open-o', __('Progetti')],
        ],
        'Anomalie' => [
            ['statuses', 'statuses.manage', 'admin.statuses', 'fa-random', __('Stati e workflow')],
            ['custom_fields', 'custom_fields.manage', 'admin.custom-fields', 'fa-list-ul', __('Campi')],
            ['tags', ['tags.manage', 'manage.view'], 'manage.tags', 'fa-tags', __('Etichette')],
        ],
        'Integrazioni' => [
            ['webhooks', 'webhooks.manage', 'admin.webhooks', 'fa-plug', __('Webhook')],
            ['mcp', 'mcp.manage', 'admin.mcp', 'fa-magic', __('AI e MCP')],
        ],
        'Sistema' => [
            ['settings', 'config.set', 'admin.settings', 'fa-sliders', __('Impostazioni')],
            ['appearance', 'config.set', 'manage.appearance', 'fa-paint-brush', __('Aspetto')],
            ['system', 'system.view', 'admin.system', 'fa-heartbeat', __('Stato')],
            ['audit', 'audit.view', 'admin.audit', 'fa-history', __('Registro')],
        ],
    ];
@endphp
<nav class="adm-nav noprint" aria-label="{{ __('Sezioni di Gestisci') }}">
@foreach ($groups as $group => $pages)
@php($allowed = array_filter($pages, fn (array $page): bool => auth()->user()?->canAny((array) $page[1]) ?? false))
@if ($allowed !== [])
	<div class="adm-nav-group">
		<span class="adm-nav-label" @if ($group === '') aria-hidden="true" @endif>{{ __($group !== '' ? $group : 'Gestisci') }}</span>
		<ul>
@foreach ($allowed as [$key, $permission, $route, $icon, $label])
			<li><a href="{{ route($route) }}" @class(['is-active' => $active === $key]) @if ($active === $key) aria-current="page" @endif><i class="fa {{ $icon }}" aria-hidden="true"></i> {{ $label }}</a></li>
@endforeach
		</ul>
	</div>
@endif
@endforeach
</nav>
