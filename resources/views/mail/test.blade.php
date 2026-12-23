<x-mail.layout :title="__('Le email funzionano')" :preview="__('Tracker riesce a spedire messaggi da questo server.')" :message="$message ?? null" :reason="__('Prova chiesta dalle impostazioni di Tracker.')">
	<p style="margin:0;">{{ __('Se leggi questo messaggio, il server di posta è configurato bene. Da questo indirizzo partiranno:') }}</p>
	<x-mail.box>
		<div style="line-height:1.9;">{{ __('• gli inviti ai nuovi utenti') }}<br>{{ __('• il recupero della password') }}<br>{{ __('• gli avvisi e i riepiloghi sulle anomalie') }}</div>
	</x-mail.box>
</x-mail.layout>
