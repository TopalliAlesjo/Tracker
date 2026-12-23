{{-- print_account_menu() --}}
<ul class="nav nav-tabs padding-18">
<li class="{{ $active === 'account' ? 'active' : '' }}"><a href="{{ route('account') }}">{{ __('Account') }}</a></li>
<li class="{{ $active === 'prefs' ? 'active' : '' }}"><a href="{{ route('account.prefs') }}">{{ __('Modifica preferenze') }}</a></li>
<li class="{{ $active === 'columns' ? 'active' : '' }}"><a href="{{ route('account.columns') }}">{{ __('Gestisci colonne') }}</a></li>
<li class="{{ $active === 'templates' ? 'active' : '' }}"><a href="{{ route('account.note-templates') }}">{{ __('Testi predefiniti') }}</a></li>
<li class="{{ $active === 'two_factor' ? 'active' : '' }}"><a href="{{ route('account.two-factor') }}">{{ __('Verifica in due passaggi') }}</a></li>
@can('mcp.use')<li class="{{ $active === 'tokens' ? 'active' : '' }}"><a href="{{ route('account.ai') }}">{{ __('Assistenti AI') }}</a></li>@endcan
</ul>
