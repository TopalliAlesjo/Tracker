{{-- Come layout_page_header_begin() del vecchio tracker: stessi fogli di stile, nello stesso ordine. --}}
<meta charset="utf-8">
<meta name="robots" content="noindex,follow" />
{{-- I titoli delle pagine Livewire (#[Title]) sono costanti: si traducono qui. --}}
<title>{{ isset($title) ? (is_string($translated = __($title)) ? $translated : $title).' - ' : '' }}{{ config('app.name') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
@if (($autoRefresh ?? 0) > 0)
{{-- Preferenza «Ritardo di refresh» (minuti), come view_all_bug_page.php e my_view_page.php. --}}
<meta http-equiv="refresh" content="{{ (int) $autoRefresh * 60 }}">
@endif
@php($v = fn (string $path) => asset($path).'?v='.filemtime(public_path($path)))
@php($nonce = \Illuminate\Support\Facades\Vite::cspNonce())
<script nonce="{{ $nonce }}" src="{{ $v('ui/js/theme-init.js') }}"></script>
@auth<link rel="alternate" type="application/rss+xml" title="RSS" href="{{ \App\Support\Rss::url(auth()->user()) }}">
@endauth
<link rel="stylesheet" type="text/css" href="{{ $v('ui/css/default.css') }}">
@isset($login)
<link rel="stylesheet" type="text/css" href="{{ $v('ui/css/login.css') }}">
@endisset
<style>
{!! \App\Support\Ui\Appearance::statusCss() !!}
</style>
<link rel="stylesheet" type="text/css" href="{{ $v('ui/css/bootstrap-3.4.1.min.css') }}">
<link rel="stylesheet" type="text/css" href="{{ $v('ui/css/font-awesome-4.7.0.min.css') }}">
<link rel="stylesheet" type="text/css" href="{{ $v('ui/css/fonts.css') }}">
<link rel="stylesheet" type="text/css" href="{{ $v('ui/css/bootstrap-datetimepicker-4.17.49.min.css') }}">
<link rel="stylesheet" type="text/css" href="{{ $v('ui/css/dropzone-5.5.0.min.css') }}">
<link rel="stylesheet" type="text/css" href="{{ $v('ui/css/ace.min.css') }}">
<link rel="stylesheet" type="text/css" href="{{ $v('ui/css/ace-skins.min.css') }}">
<link rel="stylesheet" type="text/css" href="{{ $v('ui/css/ace-theme.css') }}">
@php($font = auth()->check() ? \App\Http\Controllers\AccountController::prefs(auth()->user())['font_family'] : 'Open Sans')
<style>
* { font-family: "{{ $font }}"; }
h1, h2, h3, h4, h5 { font-family: "{{ $font }}"; }
</style>
<link rel="stylesheet" type="text/css" href="{{ $v('ui/js/vendor/select2/select2.min.css') }}">
@foreach (['tokens', 'palettes', 'layout', 'navigation', 'components', 'forms', 'filters', 'tables', 'issues', 'timeline', 'recap', 'responsive'] as $module)
<link rel="stylesheet" type="text/css" href="{{ $v('ui/css/modern/'.$module.'.css') }}">
@endforeach
<link rel="stylesheet" type="text/css" href="{{ $v('ui/css/markdown.css') }}">
<link rel="stylesheet" type="text/css" href="{{ $v('css/tracker.css') }}">
@if (request()->routeIs('manage', 'manage.*', 'admin.*', 'install', 'situation', 'account.ai'))
@foreach (['admin', 'admin-workflow', 'admin-people', 'admin-system', 'situation'] as $sheet)
<link rel="stylesheet" type="text/css" href="{{ $v('css/'.$sheet.'.css') }}">
@endforeach
@endif
<link rel="stylesheet" href="{{ $v('vendor/prism/themes/prism.min.css') }}">
<link rel="stylesheet" href="{{ $v('vendor/prism/plugins/prism-toolbar.min.css') }}">
<link rel="icon" href="{{ asset('images/tracker-icon.svg') }}" type="image/svg+xml">
<link rel="alternate icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
<link rel="apple-touch-icon" href="{{ asset('images/tracker-180.png') }}">
{{-- Testi usati dagli script: li legge translate() in tracker-config.js. --}}
@php($scriptTexts = [
    'Caricamento…', 'Attiva tema chiaro', 'Attiva tema scuro', 'Usa tema di sistema', 'Cerca opzioni', 'Nessun risultato', 'Navigazione principale',
    'Riduci menu', 'Espandi menu', 'Qualsiasi', 'Bozza nota trovata dopo timeout sessione.', 'Bozza nota disponibile.', 'Ripristina', 'Scarta',
    'Sessione probabilmente in scadenza. Salva o rinnova la sessione.', 'Mantieni sessione attiva', 'Aspetta la fine del caricamento, poi invia di nuovo.',
    'testo del link', 'immagine', 'Caricamento non riuscito', 'Ripristinata la bozza non inviata.', 'Scarta la bozza', 'Impossibile leggere il file. Puoi scaricarlo.',
    'Impossibile caricare le versioni.', '✓ Copiato', 'scelto', '→ si può andare', '← si arriva', '⇄ andata e ritorno',
])
<meta name="translations" content="{{ json_encode(array_combine($scriptTexts, array_map(fn (string $text) => __($text), $scriptTexts)), JSON_UNESCAPED_UNICODE) }}">
<script nonce="{{ $nonce }}" src="{{ $v('ui/js/tracker-config.js') }}"></script>
<script nonce="{{ $nonce }}" src="{{ $v('ui/js/jquery-3.7.1.min.js') }}"></script>
<script nonce="{{ $nonce }}" src="{{ $v('ui/js/common.js') }}"></script>
<script nonce="{{ $nonce }}" src="{{ $v('vendor/prism/prism.min.js') }}" defer></script>
<script nonce="{{ $nonce }}" src="{{ $v('vendor/prism/plugins/prism-autoloader.min.js') }}" defer></script>
<script nonce="{{ $nonce }}" src="{{ $v('vendor/prism/plugins/prism-toolbar.min.js') }}" defer></script>
<script nonce="{{ $nonce }}" src="{{ $v('vendor/prism/plugins/prism-show-language.min.js') }}" defer></script>
<script nonce="{{ $nonce }}" src="{{ $v('vendor/prism/plugins/prism-copy-to-clipboard.min.js') }}" defer></script>
<script nonce="{{ $nonce }}" src="{{ $v('js/highlight.js') }}" defer></script>
