{{-- Modifica rapida dall'elenco (dentro il modulo delle azioni di gruppo: i pulsanti usano formaction). --}}
@if (empty($printView))
@php
    $quickRole = \App\Support\Projects\ProjectPermissions::roleIn($viewer, $ticket->project);
    $quickTargets = app(\App\Http\Controllers\TicketController::class)->statusTargets($viewer, $ticket, $quickRole);
    $quickAction = route('tickets.quick', $ticket);
@endphp
<div class="dropdown inline quick-edit">
	<a href="#" class="dropdown-toggle grey" data-toggle="dropdown" title="{{ __('Modifica rapida') }}" aria-label="{{ __('Modifica rapida di :displayId', ['displayId' => $ticket->displayId()]) }}"><i class="fa fa-caret-down"></i></a>
	<ul class="dropdown-menu dropdown-menu-left">
		<li class="dropdown-header">{{ __('Priorità') }}</li>
@foreach (\App\Support\Fields::priorities() as $value => $label)
		<li><button type="submit" formmethod="post" formaction="{{ $quickAction }}" name="priority" value="{{ $value }}" @class(['bold' => $ticket->priority === $value])>{{ $label }}</button></li>
@endforeach
@if (\App\Support\Projects\ProjectPermissions::can($viewer, $ticket->project, 'tickets.assign') && $ticket->handler_id !== $viewer->id)
		<li class="divider"></li>
		<li><button type="submit" formmethod="post" formaction="{{ $quickAction }}" name="assign_me" value="1">{{ __('Assegna a me') }}</button></li>
@endif
@if ($quickTargets->isNotEmpty())
		<li class="divider"></li>
		<li class="dropdown-header">{{ __('Stato') }}</li>
@foreach ($quickTargets as $target)
		<li><button type="submit" formmethod="post" formaction="{{ $quickAction }}" name="status" value="{{ $target->id }}"><i class="fa fa-square fa-status-box status-{{ $target->id }}-fg"></i> {{ $target->label() }}</button></li>
@endforeach
@endif
	</ul>
</div>
@endif
