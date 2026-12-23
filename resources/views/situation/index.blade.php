{{-- Situazione ticket: cruscotto per chi coordina. Regole in App\Support\Tickets\Situation. --}}
@extends('layouts.app')

@php
    use App\Support\Tickets\Situation;
    $now = $counts['subito'];
    $soon = $counts['attenzione'];
    $n = fn (int $count, string $one, string $many): string => $count === 1 ? "1 $one" : "$count $many";
    $tone = $now > 0 ? 'bad' : ($soon > 0 ? 'warn' : 'ok');
    $tiles = [
        'subito' => [__('Da sbloccare subito'), 'fa-bolt', 'bad'],
        'attenzione' => [__('Richiedono attenzione'), 'fa-exclamation-triangle', 'warn'],
        'rilascio' => [__('Pronti da rilasciare'), 'fa-rocket', 'info'],
        'scaduti' => [__('Scaduti'), 'fa-calendar-times-o', 'bad'],
        'liberi' => [__('Senza assegnatario'), 'fa-user-o', 'warn'],
        'tutti' => [__('Aperti in tutto'), 'fa-inbox', 'plain'],
    ];
    // Ricliccando il filtro attivo si torna alla prima fila.
    $toggle = fn (string $key, int|string $value): string => ($params[$key] ?? null) === $value ? route('situation') : route('situation', [$key => $value]).'#ticket';
    $listTitle = $filterLabel ?? ($view !== null ? $tiles[$view][0] : __('In prima fila'));
@endphp

@section('content')
<div class="col-xs-12 adm sit">
<header class="adm-head">
	<div class="adm-head-text">
		<h1>{{ __('Situazione ticket') }}</h1>
		<p>{{ __(':project · aggiornata alle :now', ['project' => $project?->name ?? __('Tutti i progetti'), 'now' => \App\Support\LocalTime::format(now(), 'H:i')]) }}</p>
	</div>
</header>

<section class="sit-verdict is-{{ $tone }}" aria-label="{{ __('In breve') }}">
	<i class="fa {{ ['bad' => 'fa-bolt', 'warn' => 'fa-exclamation-triangle', 'ok' => 'fa-check-circle'][$tone] }}" aria-hidden="true"></i>
	<div>
@if ($counts['tutti'] === 0)
		<strong>{{ __('Nessun ticket aperto') }}</strong>
		<span>{{ __('Non c\'è niente in attesa in questo momento.') }}</span>
@elseif ($tone === 'ok')
		<strong>{{ __('Tutto sotto controllo') }}</strong>
		<span>{{ __('Nessuna urgenza e niente di scaduto tra :counts.', ['counts' => $n($counts['tutti'], __('ticket aperto'), __('ticket aperti'))]) }}</span>
@else
		<strong>{{ $now > 0 ? $n($now, __('ticket da sbloccare subito'), __('ticket da sbloccare subito')) : __('Nessuna emergenza, ma').' '.$n($soon, __('ticket richiede attenzione'), __('ticket richiedono attenzione')) }}</strong>
		<span>{{ __('Parti da') }} <a href="{{ route('tickets.show', $first['ticket']) }}">{{ $first['ticket']->summary }}</a>{{ __(': :status da :first.', ['status' => $first['ticket']->status->label(), 'first' => $first['days'] === 0 ? __('oggi') : $n($first['days'], __('giorno'), __('giorni'))]) }}</span>
@endif
	</div>
</section>

<nav class="sit-tiles" aria-label="{{ __('Numeri principali: scegline uno per vedere i ticket') }}">
@foreach ($tiles as $key => [$label, $icon, $color])
	<a href="{{ $toggle('vista', $key) }}" @class(['sit-tile', 'is-'.($counts[$key] > 0 ? $color : 'zero'), 'is-active' => $view === $key]) @if ($view === $key) aria-current="true" @endif>
		<i class="fa {{ $icon }}" aria-hidden="true"></i>
		<strong>{{ $counts[$key] }}</strong>
		<span>{{ $label }}</span>
	</a>
@endforeach
</nav>

<div class="sit-layout">
<x-admin.card id="ticket" :title="$listTitle" :count="$found" :description="$isFiltered ? null : __('Dal più grave: in cima ciò che è urgente e fermo, a partire da chi aspetta solo il rilascio.')" flush class="sit-list">
@if ($isFiltered)
	<x-slot:actions><a class="btn btn-white btn-sm" href="{{ route('situation') }}"><i class="fa fa-times" aria-hidden="true"></i>{{ __('Togli il filtro') }}</a></x-slot:actions>
@endif
@forelse ($groups as $level => $rows)
	<div class="sit-group is-{{ $level }}">
		<h3><span class="sit-dot" aria-hidden="true"></span>{{ __(Situation::LEVELS[$level][0]) }} <span class="adm-count">{{ $levelTotals[$level] }}</span><small>{{ __(Situation::LEVELS[$level][1]) }}</small></h3>
		<ol>
@foreach ($rows as $row)
@php($ticket = $row['ticket'])
			<li>
				<div class="sit-what">
					<a class="sit-title" href="{{ route('tickets.show', $ticket) }}">{{ $ticket->summary }}</a>
					<div class="sit-meta"><span>{{ $ticket->displayId() }}</span>@if ($byProject->count() > 1)<span>{{ $ticket->project->name }}</span>@endif<span>{{ $row['next'] }}</span></div>
					<div class="sit-why">
@if ($ticket->priority >= (int) config('tracker.fields.high_priority', 40))
						<span @class(['adm-badge', 'is-bad' => $ticket->priority >= (int) config('tracker.fields.urgent_priority', 50), 'is-warn' => $ticket->priority < (int) config('tracker.fields.urgent_priority', 50)])>{{ __('Priorità :priorityLabel', ['priorityLabel' => $ticket->priorityLabel()]) }}</span>
@endif
@if ($row['overdue'] !== null)
						<span class="adm-badge is-bad"><i class="fa fa-calendar-times-o" aria-hidden="true"></i>{{ $row['overdue'] === 0 ? __('Scaduto oggi') : __('Scaduto da').' '.$n($row['overdue'], __('giorno'), __('giorni')) }}</span>
@elseif ($ticket->due_date !== null && $ticket->due_date->lessThan(now()->addDays(3)))
						<span class="adm-badge is-warn"><i class="fa fa-calendar" aria-hidden="true"></i>{{ __('Scade il :due_date', ['due_date' => \App\Support\LocalTime::format($ticket->due_date, 'd/m')]) }}</span>
@endif
@if ($ticket->severity >= (int) config('tracker.fields.significant_severity', 60))
						<span class="adm-badge">{{ __('Gravità :severityLabel', ['severityLabel' => $ticket->severityLabel()]) }}</span>
@endif
					</div>
				</div>
				<div class="sit-state">{{ \App\Support\Ui\TicketUi::statusPill($ticket->status) }}<span @class(['sit-days', 'is-late' => $row['late']])>@if ($row['late'])<i class="fa fa-clock-o" aria-hidden="true"></i>@endif{{ $row['days'] === 0 ? __('da oggi') : __('da').' '.$n($row['days'], __('giorno'), __('giorni')) }}</span></div>
				<div class="sit-who">{{ \App\Support\Ui\TicketUi::personChip($ticket->handler, __('nessuno')) }}</div>
			</li>
@endforeach
		</ol>
	</div>
@empty
@if ($isFiltered)
	<x-admin.empty icon="fa-check-circle" :title="__('Nessun ticket qui')">{{ __('Con questo filtro non c\'è niente in attesa.') }}</x-admin.empty>
@else
	<x-admin.empty icon="fa-check-circle" :title="__('Niente da sbloccare')">{{ __('Tutti i ticket aperti procedono nei tempi.') }}
		<x-slot:actions><a class="btn btn-white" href="{{ route('situation', ['vista' => 'tutti']) }}">{{ __('Vedi i ticket aperti') }}</a></x-slot:actions>
	</x-admin.empty>
@endif
@endforelse
@if ($found > $shown)
	<x-slot:footer>
		<span class="adm-hint">{{ __(':shown di :found', ['shown' => $shown, 'found' => $found]) }}</span><span class="adm-spacer"></span>
@if ($canExpand)
		<a class="btn btn-white btn-sm" href="{{ route('situation', $params + ['tutti' => 1]) }}#ticket">{{ __('Mostra tutti') }}</a>
@else
		<a class="btn btn-white btn-sm" href="{{ route('tickets.index') }}">{{ __('Apri l\'elenco anomalie') }}</a>
@endif
	</x-slot:footer>
@endif
</x-admin.card>

<div class="adm-stack">
@if ($byStatus->isNotEmpty())
@php($max = $byStatus->max('total'))
	<x-admin.card :title="__('Dove si fermano')" icon="fa-hourglass-half">
		<ul class="sit-bars">
@foreach ($byStatus as $row)
			<li><a href="{{ $toggle('stato', $row['status']->id) }}" @class(['is-active' => $status === $row['status']->id]) title="{{ __(':row: :row2 aperti, :row3 fermi oltre la soglia', ['row' => $row['status']->label(), 'row2' => $row['total'], 'row3' => $row['late']]) }}">
				<span class="sit-bar-name">{{ $row['status']->label() }}</span><span class="sit-bar-num">{{ $row['total'] }}</span>
				<span class="sit-bar" aria-hidden="true">@if ($row['late'] > 0)<i class="is-late" style="width: {{ round($row['late'] / $max * 100, 2) }}%"></i>@endif @if ($row['total'] > $row['late'])<i style="width: {{ round(($row['total'] - $row['late']) / $max * 100, 2) }}%"></i>@endif</span>
			</a></li>
@endforeach
		</ul>
		<p class="sit-legend"><span><i class="is-late" aria-hidden="true"></i>{{ __('Fermi da troppo') }}</span><span><i aria-hidden="true"></i>{{ __('Nei tempi') }}</span></p>
	</x-admin.card>
	<x-admin.card :title="__('Chi ha in mano cosa')" icon="fa-users" flush>
		<ul class="sit-people">
@foreach ($byPerson as $row)
@php($id = (int) $row['user']?->id)
@php($name = $row['user'] === null ? __('Nessuno') : (trim($row['user']->name) ?: $row['user']->username))
			<li><a href="{{ $toggle('persona', $id) }}" @class(['is-active' => $person === $id])>
				<span class="sit-person"><strong>{{ $name }}</strong>@if ($row['user']?->isAbsent())<small>{{ __('Assente fino al :absent_until', ['absent_until' => \App\Support\Locales::date($row['user']->absent_until, 'd/m')]) }}</small>@elseif ($row['user'] === null)<small>{{ __('Da assegnare') }}</small>@endif</span>
@if ($row['hot'] > 0)
				<span class="adm-badge is-bad">{{ __(':row da sbloccare', ['row' => $row['hot']]) }}</span>
@endif
				<span class="sit-bar-num">{{ $row['total'] }}</span>
			</a></li>
@endforeach
		</ul>
	</x-admin.card>
@endif
@if ($byProject->count() > 1)
	<x-admin.card :title="__('Progetti')" icon="fa-folder-open-o" flush>
		<ul class="sit-people">
@foreach ($byProject as $row)
			<li><a href="{{ $toggle('progetto', $row['id']) }}" @class(['is-active' => $projectFilter === $row['id']])>
				<span class="sit-person"><strong>{{ $row['name'] }}</strong></span>
@if ($row['hot'] > 0)
				<span class="adm-badge is-bad">{{ __(':row da sbloccare', ['row' => $row['hot']]) }}</span>
@endif
				<span class="sit-bar-num">{{ $row['total'] }}</span>
			</a></li>
@endforeach
		</ul>
	</x-admin.card>
@endif
@php($last = $trend[count($trend) - 1])
@php($peak = max(1, ...array_map(fn (array $w): int => max($w['opened'], $w['resolved']), $trend)))
	<x-admin.card :title="__('Ultime :trend settimane', ['trend' => count($trend)])" icon="fa-bar-chart-o" :description="__('Questa settimana: :last, :last2.', ['last' => $n($last['opened'], __('aperto'), __('aperti')), 'last2' => $n($last['resolved'], __('risolto'), __('risolti'))])">
		<div class="sit-trend" aria-hidden="true">
@foreach ($trend as $week)
			<div title="{{ __('Settimana del :week: :week2 aperti, :week3 risolti', ['week' => $week['label'], 'week2' => $week['opened'], 'week3' => $week['resolved']]) }}"><span><i class="is-opened" style="height: {{ round($week['opened'] / $peak * 100, 2) }}%"></i><i class="is-resolved" style="height: {{ round($week['resolved'] / $peak * 100, 2) }}%"></i></span><small>{{ $week['label'] }}</small></div>
@endforeach
		</div>
		<p class="sit-legend"><span><i class="is-opened" aria-hidden="true"></i>{{ __('Aperti') }}</span><span><i class="is-resolved" aria-hidden="true"></i>{{ __('Risolti') }}</span></p>
		<details class="sys-raw"><summary>{{ __('Vedi i numeri') }}</summary>
			<table class="sit-numbers"><thead><tr><th scope="col">{{ __('Settimana del') }}</th><th scope="col">{{ __('Aperti') }}</th><th scope="col">{{ __('Risolti') }}</th></tr></thead><tbody>
@foreach (array_reverse($trend) as $week)
				<tr><th scope="row">{{ $week['label'] }}</th><td>{{ $week['opened'] }}</td><td>{{ $week['resolved'] }}</td></tr>
@endforeach
			</tbody></table>
		</details>
	</x-admin.card>
</div>
</div>

<details class="sys-details">
	<summary>{{ __('Come viene deciso l\'ordine') }}</summary>
	<div class="sit-rules">
		<p>{{ __('Un ticket è «fermo» quando resta nello stesso stato troppo a lungo. Più è urgente, meno può aspettare:') }}</p>
		<ul>
@foreach ((array) config('tracker.dashboard.max_days') as $from => $days)
			<li><strong>{{ $from === 0 ? __('Altre priorità') : __('Priorità').' '.\App\Support\Fields::priorityLabel((int) $from) }}</strong>: {{ $n((int) $days, __('giorno'), __('giorni')) }}</li>
@endforeach
		</ul>
		<p>{{ __('A pari urgenza viene prima chi aspetta solo il rilascio, poi il più grave, poi chi aspetta da più tempo. Note e altre modifiche non azzerano l\'attesa: conta solo il cambio di stato.') }}</p>
	</div>
</details>
</div>
@endsection
