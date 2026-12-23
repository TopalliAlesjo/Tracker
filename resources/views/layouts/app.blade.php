{{--
    Layout del vecchio tracker (core/layout_api.php: layout_page_begin / layout_page_end):
    navbar, sidebar, breadcrumb, contenuto, footer. Stessa struttura HTML e
    stesse classi, così i fogli di stile css/modern valgono anche qui.
--}}
@php
    /** @var \App\Models\User $user */
    $user = auth()->user();
    // Nella pagina di un'anomalia la barra mostra il suo progetto ($g_project_override del vecchio tracker).
    $currentProject = $projectOverride ?? \App\Support\Ui\CurrentProject::get($user);
    $sidebar = \App\Support\Ui\Navigation::sidebar($user);
    $projectTree = \App\Support\Ui\Navigation::projectTree($user);
    $canReport = \App\Support\Ui\CurrentProject::canAny($user, 'tickets.report');
    $canInvite = \App\Support\Roles::allows($user->role, 'users.manage');
    $sidebarCollapsed = str_contains((string) ($_COOKIE['TRACKER_COLLAPSE_SETTINGS'] ?? ''), 'sidebar:1');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-palette="{{ \App\Support\Ui\Appearance::palette() }}" data-cookie-path="/" data-session-warning="{{ (int) config('tracker.general.session_expiry_warning_seconds', 1200) }}" data-keepalive-url="{{ route('session.keepalive') }}">
<head>
    @include('layouts.head')
</head>
<body class="skin-3" @isset($pageId) id="{{ $pageId }}" @endisset data-prismjs-copy="{{ __('Copia') }}" data-prismjs-copy-success="{{ __('✓ Copiato') }}" data-prismjs-copy-error="{{ __('Premi Ctrl+C per copiare') }}">
<div id="navbar" class="navbar navbar-default navbar-collapse navbar-fixed-top noprint"><div id="navbar-container" class="navbar-container"><button id="menu-toggler" type="button" class="navbar-toggle menu-toggler pull-left hidden-lg hidden-md" data-target="#sidebar"><span class="sr-only">{{ __('Mostra/nascondi menu') }}</span><span class="icon-bar"></span><span class="icon-bar"></span><span class="icon-bar"></span></button><div class="navbar-header"><a href="{{ route('home') }}" class="navbar-brand"><img class="brand-mark" src="{{ asset('images/tracker-light.svg') }}" alt="" width="46" height="46"><span class="smaller-75">{{ config('app.name') }}</span></a><button type="button" class="navbar-toggle navbar-toggle collapsed pull-right hidden-sm hidden-md hidden-lg" data-toggle="collapse" data-target=".navbar-buttons,.navbar-menu"><span class="sr-only">{{ __('Mostra/nascondi menu utente') }}</span><i class="fa fa-user ace-icon fa-2x white" ></i> </button></div><div class="navbar-buttons navbar-header navbar-collapse collapse"><ul class="nav ace-nav"><li class="notifications-menu-item">@php($unread = auth()->user()->unreadNotifications()->count())<a href="{{ route('notifications.index') }}" class="notifications-bell" title="{{ $unread > 0 ? __('Notifiche: :count da leggere', ['count' => $unread]) : __('Notifiche') }}" aria-label="{{ $unread > 0 ? __('Notifiche: :count da leggere', ['count' => $unread]) : __('Notifiche') }}"><i class="fa fa-bell{{ $unread > 0 ? '' : '-o' }}" aria-hidden="true"></i>@if ($unread > 0)<span class="badge badge-important">{{ $unread > 99 ? '99+' : $unread }}</span>@endif</a></li><li class="theme-menu-item"><button type="button" class="theme-toggle" aria-label="{{ __('Cambia tema') }}" title="{{ __('Cambia tema') }}"><i class="fa fa-moon-o" aria-hidden="true"></i><span class="sr-only">{{ __('Cambia tema') }}</span></button></li>@if ($canReport || $canInvite)<li class="hidden-sm hidden-xs"><div class="btn-group btn-corner padding-right-8 padding-left-8">@if ($canReport)<a class="btn btn-primary btn-sm" href="{{ route('tickets.create') }}" data-shortcut="new"><i class="fa fa-edit " ></i> {{ __('Nuova anomalia') }}</a>@endif @if ($canInvite)<a class="btn btn-primary btn-sm" href="{{ route('admin.users.create') }}"><i class="fa fa-user-plus " ></i> {{ __('Invita utenti') }}</a>@endif</div></li>@endif
<li class="grey" id="dropdown_projects_menu">
<a data-toggle="dropdown" href="#" class="dropdown-toggle" title="{{ __('Progetto: :currentProject', ['currentProject' => $currentProject?->name ?? __('Tutti i progetti')]) }}">
<span class="navbar-project">{{ $currentProject?->name ?? __('Tutti i progetti') }}</span>
<i class="fa fa-angle-down ace-icon bigger-110" ></i>
</a>
<ul id="projects-list" class=" dropdown-menu dropdown-menu-right dropdown-yellow dropdown-caret dropdown-close">
<li><div class="projects-searchbox"><input class="search form-control input-md" placeholder="{{ __('Ricerca') }}" /></div></li>
<li class="divider"></li>
<li><div class="scrollable-menu">
<ul class="list dropdown-yellow no-margin">
<li @if ($currentProject === null) class="active" @endif><a class="project-link" href="{{ route('project.set', ['project_id' => 0]) }}">{{ __('Tutti i progetti') }}</a></li>
<li class="divider"></li>
@foreach ($projectTree as [$project, $depth])
<li @if ($currentProject?->id === $project->id) class="active" @endif><a class="project-link" href="{{ route('project.set', ['project_id' => $project->id]) }}">{!! $depth > 0 ? str_repeat('&nbsp;', 4 * $depth).'&nbsp;' : '' !!}{{ $project->name }}</a></li>
@endforeach
</ul>
</div>
</li>
</ul>
</li>
<li class="grey"><a data-toggle="dropdown" href="#" class="dropdown-toggle"><i class="fa fa-user ace-icon fa-2x white" ></i> <span class="user-info">{{ $user->username }}</span><i class="fa fa-angle-down ace-icon bigger-110" ></i></a><ul class="user-menu dropdown-menu dropdown-menu-right dropdown-yellow dropdown-caret dropdown-close"><li><a href="{{ route('account') }}"><i class="fa fa-user ace-icon" ></i> {{ __('Account') }}</a></li>@can('mcp.use')<li><a href="{{ route('account.ai') }}"><i class="fa fa-magic ace-icon" ></i> {{ __('Assistenti AI') }}</a></li>@endcan<li class="divider"></li><li><form method="post" action="{{ route('logout') }}" class="user-menu-logout">@csrf<button type="submit"><i class="fa fa-sign-out ace-icon" ></i> {{ __('Esci') }}</button></form></li></ul></li></ul></div></div></div><div class="main-container" id="main-container">
<div id="sidebar" role="navigation" aria-label="{{ __('Navigazione principale') }}" class="sidebar sidebar-fixed responsive compact {{ $sidebarCollapsed ? 'menu-min' : '' }}"><ul class="nav nav-list">@foreach ($sidebar as $item)<li @if (request()->routeIs(...$item['active'])) class="active" @endif>
<a href="{{ route($item['route']) }}" title="{{ $item['title'] }}">
<i class="fa {{ $item['icon'] }} menu-icon" ></i>
<span class="menu-text"> {{ $item['title'] }} </span>
</a>
<b class="arrow"></b>
</li>
@endforeach
</ul><div id="sidebar-btn" role="button" tabindex="0" aria-label="{{ __('Riduci menu') }}" class="sidebar-toggle sidebar-collapse"><i data-icon2="ace-icon fa fa-angle-right" data-icon1="ace-icon fa fa-angle-left"
  class="ace-icon fa {{ $sidebarCollapsed ? 'fa-angle-right' : 'fa-angle-left' }}"></i><span class="sidebar-toggle-label">{{ __('Riduci menu') }}</span></div></div><div class="main-content">
<div id="breadcrumbs" class="breadcrumbs noprint">
<ul class="breadcrumb">
  <li><i class="fa fa-user home-icon active" ></i>  <a href="{{ route('account') }}">{{ $user->username }}</a>
  <span class="label hidden-xs label-default arrowed">{{ \App\Support\Roles::label($currentProject !== null ? \App\Support\Projects\ProjectPermissions::roleIn($user, $currentProject) : $user->role) }}</span></li>
</ul>
@php($recent = \App\Support\Ui\RecentlyVisited::tickets($user))
@if (auth()->user()->isAbsent())<div class="nav-recent absence-notice"><i class="fa fa-plane"></i> {{ __('Sei segnato come assente fino al :absent_until.', ['absent_until' => \App\Support\Locales::date(auth()->user()->absent_until, 'd/m/Y')]) }} <a href="{{ route('account') }}#absent_until">{{ __('Modifica') }}</a></div>@endif
@if ($recent->isNotEmpty())<div class="nav-recent hidden-xs">{{ __('Esaminate di recente:') }} @foreach ($recent as $visited)<a href="{{ route('tickets.show', $visited) }}" title="[{{ $visited->status->label() }}] {{ $visited->summary }}">{{ $visited->displayId() }}</a>@if (! $loop->last), @endif @endforeach</div>@endif<div id="nav-search" class="nav-search"><form class="form-search" method="post" action="{{ route('tickets.jump') }}">@csrf<span class="input-icon"><input type="text" name="bug_id" autocomplete="off" class="nav-search-input" placeholder="{{ __('Anomalia # o testo') }}" title="{{ __('Numero o codice dell\'anomalia, oppure testo da cercare') }}" data-shortcut="search"><i class="fa fa-search ace-icon nav-search-icon" ></i></span></form></div>
</div>
<div class="page-content">
<div class="row">
@if (session('drafts_clear'))
<span hidden data-clear-drafts="{{ json_encode(session('drafts_clear')) }}"></span>
@endif
@if (session('status'))
<div class="col-md-12 col-xs-12"><div class="alert alert-success" role="status">{{ session('status') }}</div></div>
@endif
@if (isset($errors) && $errors->any() && empty($inlineErrors))
<div class="col-md-12 col-xs-12"><div class="alert alert-danger" role="alert">@foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div></div>
@endif
{{ $slot ?? '' }}
@yield('content')
</div>
</div>
</div>
<div class="clearfix"></div>
<div class="footer noprint">
<div class="footer-inner">
<div class="footer-content">
<div class="col-md-6 col-xs-12 no-padding">
<address>
<strong>{{ config('app.name') }}</strong> <br>
<small>{{ __('Copyright © :date', ['date' => date('Y')]) }}</small><br>
</address>
</div>
<div class="col-md-6 col-xs-12">
</div>
</div>
</div>
</div>
<a class="btn-scroll-up btn btn-sm btn-inverse display" id="btn-scroll-up" href="#">
<i class="fa fa-angle-double-up ace-icon icon-only bigger-110" ></i>
</a>
</div>
@include('partials.shortcuts', ['context' => ($pageId ?? '') === 'view-issue-page' ? 'ticket' : (($pageId ?? '') === 'view-issues-page' ? 'list' : '')])
<dialog id="attachment-dialog" class="attachment-dialog" aria-labelledby="attachment-dialog-title"><div class="attachment-dialog-bar"><h2 id="attachment-dialog-title" class="attachment-dialog-title"></h2><a class="btn btn-xs btn-primary btn-white btn-round" data-attachment-download href="#"><i class="fa fa-download" aria-hidden="true"></i> {{ __('Scarica') }}</a><button type="button" class="attachment-dialog-close" data-attachment-close aria-label="{{ __('Chiudi anteprima') }}"><i class="fa fa-times" aria-hidden="true"></i></button></div><div class="attachment-dialog-body" data-attachment-body></div></dialog>
<dialog id="shortcuts-dialog" class="shortcuts-dialog" aria-labelledby="shortcuts-title">
	<form method="dialog"><button type="submit" class="close" aria-label="{{ __('Chiudi') }}">&times;</button></form>
	<h4 id="shortcuts-title">{{ __('Scorciatoie da tastiera') }}</h4>
	<table class="table table-condensed no-margin">
		<tr><td><kbd>c</kbd></td><td>{{ __('Nuova anomalia') }}</td></tr>
		<tr><td><kbd>/</kbd></td><td>{{ __('Cerca') }}</td></tr>
		<tr><td><kbd>g</kbd> <kbd>t</kbd></td><td>{{ __('Elenco anomalie') }}</td></tr>
		<tr><td><kbd>g</kbd> <kbd>h</kbd></td><td>{{ __('La mia vista') }}</td></tr>
		<tr><td><kbd>j</kbd> / <kbd>k</kbd></td><td>{{ __('Anomalia successiva / precedente nell\'elenco') }}</td></tr>
		<tr><td><kbd>o</kbd> o <kbd>{{ __('Invio') }}</kbd></td><td>{{ __('Apri l\'anomalia scelta') }}</td></tr>
		<tr><td><kbd>x</kbd></td><td>{{ __('Seleziona l\'anomalia scelta') }}</td></tr>
		<tr><td><kbd>[</kbd> / <kbd>]</kbd></td><td>{{ __('Pagina precedente / successiva') }}</td></tr>
		<tr><td><kbd>e</kbd></td><td>{{ __('Modifica l\'anomalia') }}</td></tr>
		<tr><td><kbd>n</kbd></td><td>{{ __('Scrivi una nota') }}</td></tr>
		<tr><td><kbd>w</kbd></td><td>{{ __('Tieni sotto controllo') }}</td></tr>
		<tr><td><kbd>?</kbd></td><td>{{ __('Questa finestra') }}</td></tr>
	</table>
</dialog>
@include('layouts.scripts')
</body>
</html>
