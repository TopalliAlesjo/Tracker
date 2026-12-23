<x-mail.layout :title="$headline" :preview="collect($tickets)->pluck('ticket_summary')->take(3)->implode(' · ')" :message="$message ?? null" :reason="__('Il riepilogo arriva una volta al giorno, solo se ci sono novità.')" prefs>
	<p style="margin:0;">{{ __('Ciao :name, ecco cosa è cambiato dall\'ultimo riepilogo.', ['name' => $name]) }}</p>
@foreach ($tickets as $ticket)
	<x-mail.box>
		<div class="t-muted" style="font-size:13px;color:#646b74;">{{ $ticket['project'] }} · #{{ $ticket['ticket_id'] }}</div>
		<div style="margin:3px 0 8px;font-size:16px;line-height:1.4;font-weight:600;"><a class="t-link" href="{{ route('tickets.show', $ticket['ticket_id']) }}" style="color:#b01226;text-decoration:none;">{{ $ticket['ticket_summary'] }}</a></div>
@foreach ($ticket['lines'] as $line)
		<div style="font-size:14px;line-height:1.7;">• {{ $line }}</div>
@endforeach
	</x-mail.box>
@endforeach
	<x-mail.button :url="$actionUrl">{{ $actionText }}</x-mail.button>
</x-mail.layout>
