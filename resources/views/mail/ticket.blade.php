<x-mail.layout :title="$headline" :preview="$ticket->displayId().' '.$ticket->summary" :message="$message ?? null" :reason="__('La ricevi perché sei coinvolto in questa anomalia o nel suo progetto.')" prefs>
	<x-mail.box>
		<div class="t-muted" style="font-size:13px;color:#646b74;">{{ $ticket->project->name }} · {{ $ticket->displayId() }}</div>
		<div style="margin:3px 0 12px;font-size:17px;line-height:1.4;font-weight:600;"><a class="t-text" href="{{ $actionUrl }}" style="color:#17191c;text-decoration:none;">{{ $ticket->summary }}</a></div>
		<span style="display:inline-block;padding:3px 11px;border-radius:999px;background:{{ $ticket->status->color }};color:{{ $ticket->status->textColor() }};font-size:12.5px;font-weight:600;">{{ $ticket->status->label() }}</span>
		<span class="t-muted" style="font-size:13px;color:#646b74;">&nbsp; {{ __('Priorità :priority  ·  :handler', ['priority' => \App\Support\Fields::priorityLabel($ticket->priority), 'handler' => $handler !== null ? __('Assegnata a :name', ['name' => $handler]) : __('Non assegnata')]) }}</span>
	</x-mail.box>
@if ($body !== null)
	<div class="t-muted" style="margin:22px 0 8px;font-size:13px;font-weight:600;color:#646b74;">{{ $bodyLabel }}</div>
	<div class="t-rich t-line" style="padding-left:16px;border-left:3px solid #e0e3e7;color:#24282d;word-break:break-word;">{{ $body }}</div>
@endif
	<x-mail.button :url="$actionUrl">{{ $actionText }}</x-mail.button>
</x-mail.layout>
