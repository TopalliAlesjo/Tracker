{{-- Elenco delle scorciatoie da tastiera, aperto con «?». --}}
<dialog class="shortcuts-dialog" aria-labelledby="shortcuts-title">
    <h2 id="shortcuts-title">{{ __('Scorciatoie da tastiera') }}</h2>
    <dl class="facts">
        <dt><kbd>/</kbd></dt><dd>{{ __('Cerca') }}</dd>
        <dt><kbd>c</kbd></dt><dd>{{ __('Nuovo ticket') }}</dd>
        <dt><kbd>g</kbd> <kbd>t</kbd></dt><dd>{{ __('Vai ai ticket') }}</dd>
        <dt><kbd>g</kbd> <kbd>h</kbd></dt><dd>{{ __('Vai alla mia vista') }}</dd>
        @if (($context ?? '') === 'list')
            <dt><kbd>j</kbd> / <kbd>k</kbd></dt><dd>{{ __('Ticket successivo / precedente') }}</dd>
            <dt><kbd>o</kbd> / <kbd>{{ __('Invio') }}</kbd></dt><dd>{{ __('Apri il ticket evidenziato') }}</dd>
            <dt><kbd>x</kbd></dt><dd>{{ __('Seleziona il ticket evidenziato') }}</dd>
            <dt><kbd>[</kbd> / <kbd>]</kbd></dt><dd>{{ __('Pagina precedente / successiva') }}</dd>
        @endif
        @if (($context ?? '') === 'ticket')
            <dt><kbd>n</kbd></dt><dd>{{ __('Scrivi una nota') }}</dd>
            <dt><kbd>w</kbd></dt><dd>{{ __('Segui / smetti di seguire') }}</dd>
            <dt><kbd>{{ __('Ctrl') }}</kbd> <kbd>{{ __('Invio') }}</kbd></dt><dd>{{ __('Salva la nota') }}</dd>
        @endif
        <dt><kbd>?</kbd></dt><dd>{{ __('Questo elenco') }}</dd>
    </dl>
    <form method="dialog"><button class="btn btn-primary btn-white btn-round btn-sm" type="submit">{{ __('Chiudi') }}</button></form>
</dialog>
