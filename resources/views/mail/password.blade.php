<x-mail.layout :title="$headline" :preview="$intro" :message="$message ?? null" :reason="$invite ? __('La ricevi perché un amministratore ti ha invitato.') : __('La ricevi perché qualcuno ha chiesto una nuova password per questo indirizzo.')">
	<p style="margin:0;">{{ __('Ciao :name, :intro', ['name' => $name, 'intro' => $intro]) }}</p>
	<x-mail.box>
		<div class="t-muted" style="font-size:13px;color:#646b74;">{{ __('Il tuo nome utente') }}</div>
		<div style="font-size:17px;font-weight:600;">{{ $username }}</div>
	</x-mail.box>
	<x-mail.button :url="$actionUrl" fallback>{{ $actionText }}</x-mail.button>
	<p class="t-muted" style="margin:18px 0 0;font-size:13.5px;color:#646b74;">{{ $expiry }}</p>
</x-mail.layout>
