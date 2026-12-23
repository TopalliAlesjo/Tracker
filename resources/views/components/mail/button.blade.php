{{-- Pulsante; fallback = mostra anche l'indirizzo, per i programmi che non aprono i link. --}}
@props(['url', 'fallback' => false])
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0 0;"><tr><td bgcolor="#c8142a" style="border-radius:8px;background:#c8142a;"><a href="{{ $url }}" style="display:inline-block;padding:12px 24px;font-family:'Segoe UI',-apple-system,BlinkMacSystemFont,Roboto,Helvetica,Arial,sans-serif;font-size:15px;font-weight:600;line-height:1.3;color:#ffffff;text-decoration:none;">{{ $slot }}</a></td></tr></table>
@if ($fallback)
<p class="t-muted" style="margin:20px 0 0;font-size:12.5px;line-height:1.5;color:#646b74;">{{ __('Se il pulsante non funziona, copia questo indirizzo nel browser:') }}<br><a class="t-link" href="{{ $url }}" style="color:#b01226;word-break:break-all;">{{ $url }}</a></p>
@endif
