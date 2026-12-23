{{--
    Cornice di tutte le email. Tabelle e stili in linea: Outlook e Gmail ignorano gran parte del CSS.
    message = oggetto dell'email (incorpora il logo, che così si vede senza scaricare immagini);
    preview = testo mostrato nell'elenco dei messaggi; reason = perché la si riceve.
--}}
@props(['title', 'preview', 'message' => null, 'reason' => null, 'prefs' => false])
@php($font = "font-family:'Segoe UI',-apple-system,BlinkMacSystemFont,Roboto,Helvetica,Arial,sans-serif;")
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title>{{ $title }}</title>
<style>
.t-rich p { margin: 0 0 12px; }
.t-rich > :last-child { margin-bottom: 0; }
.t-rich a, .t-link { color: #b01226; }
.t-rich pre { margin: 0 0 12px; padding: 12px; border-radius: 6px; background: #eceef1; font: 13px/1.5 Consolas, Menlo, monospace; white-space: pre-wrap; word-break: break-word; }
.t-rich code { font-family: Consolas, Menlo, monospace; font-size: 13px; }
.t-rich blockquote { margin: 0 0 12px; padding-left: 12px; border-left: 3px solid #cfd3d8; color: #5b626b; }
.t-rich ul, .t-rich ol { margin: 0 0 12px; padding-left: 22px; }
.t-rich table { border-collapse: collapse; margin: 0 0 12px; }
.t-rich th, .t-rich td { padding: 5px 9px; border: 1px solid #d9dce0; text-align: left; }
@media (max-width: 620px) { .t-pad { padding-left: 20px !important; padding-right: 20px !important; } }
@media (prefers-color-scheme: dark) {
	.t-bg { background: #111315 !important; }
	.t-card { background: #1d2023 !important; border-color: #33383d !important; border-top-color: #c8142a !important; }
	.t-box { background: #262a2e !important; border-color: #3a4046 !important; }
	.t-text, .t-rich { color: #eceef0 !important; }
	.t-muted, .t-rich blockquote { color: #a9b0b7 !important; }
	.t-line { border-color: #33383d !important; }
	.t-rich a, .t-link { color: #ff8a95 !important; }
	.t-rich pre { background: #111315 !important; }
}
</style>
</head>
<body class="t-bg" style="margin:0;padding:0;background:#f1f2f4;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $preview }}{!! str_repeat('&#8199;&#65279;&#847; ', 40) !!}</div>
<table role="presentation" class="t-bg" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f2f4;"><tr><td align="center" style="padding:28px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;">
<tr><td style="padding:0 4px 16px;">
	<table role="presentation" cellpadding="0" cellspacing="0"><tr>
@if ($message !== null)
		<td style="padding-right:12px;"><img src="{{ $message->embed(public_path('images/tracker-180.png')) }}" width="38" height="38" alt="" style="display:block;border:0;border-radius:9px;"></td>
@endif
		<td class="t-text" style="{{ $font }}font-size:18px;font-weight:700;color:#17191c;">{{ config('app.name') }}</td>
	</tr></table>
</td></tr>
<tr><td class="t-card" style="background:#ffffff;border:1px solid #e0e3e7;border-top:4px solid #c8142a;border-radius:10px;">
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td class="t-pad t-text" style="padding:30px 34px;{{ $font }}font-size:15px;line-height:1.6;color:#24282d;">
		<h1 class="t-text" style="margin:0 0 16px;font-size:21px;line-height:1.35;font-weight:700;color:#17191c;">{{ $title }}</h1>
		{{ $slot }}
	</td></tr></table>
</td></tr>
<tr><td class="t-muted" style="padding:18px 8px 0;{{ $font }}font-size:12.5px;line-height:1.6;color:#646b74;text-align:center;">
	@if ($reason){{ $reason }}@endif
	@if ($prefs)<a class="t-link" href="{{ route('account.prefs') }}" style="color:#b01226;">{{ __('Scegli quali email ricevere') }}</a>.@endif
	<br><a class="t-link" href="{{ url('/') }}" style="color:#b01226;">{{ preg_replace('#^https?://#', '', url('/')) }}</a>
</td></tr>
</table>
</td></tr></table>
</body>
</html>
