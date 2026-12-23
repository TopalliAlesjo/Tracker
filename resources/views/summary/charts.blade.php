{{-- Grafici del sommario in SVG (nessuna libreria esterna). I numeri restano leggibili nelle tabelle sotto. --}}
@php
    $trend = $summary->weeklyTrend();
    $times = $summary->monthlyResolutionTime();
    $w = 640; $h = 200; $pad = 28;
    $maxTrend = max(1, ...array_map(fn ($r) => max($r['opened'], $r['resolved']), $trend));
    $slot = ($w - 2 * $pad) / count($trend);
    $bar = $slot * 0.35;
    $y = fn (float $v, float $max) => $h - $pad - ($v / $max) * ($h - 2 * $pad);
    $maxDays = max(1, ...array_map(fn ($r) => (float) ($r['days'] ?? 0), $times));
    $slot2 = ($w - 2 * $pad) / count($times);
@endphp
<div class="space-10"></div>
<div class="widget-box table-responsive summary-charts">
	<div class="widget-header widget-header-small"><h4 class="widget-title lighter"><i class="fa fa-line-chart ace-icon"></i> {{ __('Andamento') }}</h4></div>
	<div class="widget-body"><div class="widget-main">
	<h5>{{ __('Aperte e risolte per settimana') }} <span class="legend"><i class="sw opened"></i> {{ __('aperte') }} <i class="sw resolved"></i> {{ __('risolte') }}</span></h5>
	<svg viewBox="0 0 {{ $w }} {{ $h }}" role="img" aria-label="{{ __('Anomalie aperte e risolte nelle ultime :trend settimane', ['trend' => count($trend)]) }}" class="chart">
		<line x1="{{ $pad }}" y1="{{ $h - $pad }}" x2="{{ $w - $pad }}" y2="{{ $h - $pad }}" class="axis"/>
		<text x="4" y="{{ $pad }}" class="tick">{{ $maxTrend }}</text>
@foreach ($trend as $i => $row)
		@php($x = $pad + $i * $slot + ($slot - 2 * $bar) / 2)
		<rect x="{{ $x }}" y="{{ $y($row['opened'], $maxTrend) }}" width="{{ $bar }}" height="{{ max(0, $h - $pad - $y($row['opened'], $maxTrend)) }}" class="opened"><title>{{ __(':row: :row2 aperte', ['row' => $row['label'], 'row2' => $row['opened']]) }}</title></rect>
		<rect x="{{ $x + $bar }}" y="{{ $y($row['resolved'], $maxTrend) }}" width="{{ $bar }}" height="{{ max(0, $h - $pad - $y($row['resolved'], $maxTrend)) }}" class="resolved"><title>{{ __(':row: :row2 risolte', ['row' => $row['label'], 'row2' => $row['resolved']]) }}</title></rect>
		@if ($i % 2 === 0)<text x="{{ $pad + $i * $slot + $slot / 2 }}" y="{{ $h - 8 }}" class="tick" text-anchor="middle">{{ $row['label'] }}</text>@endif
@endforeach
	</svg>
	<h5>{{ __('Giorni medi per risolvere, per mese') }}</h5>
@if (collect($times)->every(fn ($r) => $r['days'] === null))
	<p class="muted">{{ __('Nessuna anomalia risolta negli ultimi :times mesi.', ['times' => count($times)]) }}</p>
@else
	<svg viewBox="0 0 {{ $w }} {{ $h }}" role="img" aria-label="{{ __('Giorni medi dall\'apertura alla risoluzione negli ultimi :times mesi', ['times' => count($times)]) }}" class="chart">
		<line x1="{{ $pad }}" y1="{{ $h - $pad }}" x2="{{ $w - $pad }}" y2="{{ $h - $pad }}" class="axis"/>
@foreach ($times as $i => $row)
		@php($x = $pad + $i * $slot2 + $slot2 * 0.2)
		@if ($row['days'] !== null)
		<rect x="{{ $x }}" y="{{ $y($row['days'], $maxDays) }}" width="{{ $slot2 * 0.6 }}" height="{{ max(0, $h - $pad - $y($row['days'], $maxDays)) }}" class="days"><title>{{ __(':row: :row2 giorni (:row3 anomalie)', ['row' => $row['label'], 'row2' => $row['days'], 'row3' => $row['count']]) }}</title></rect>
		<text x="{{ $x + $slot2 * 0.3 }}" y="{{ $y($row['days'], $maxDays) - 4 }}" class="value" text-anchor="middle">{{ $row['days'] }}</text>
		@endif
		<text x="{{ $pad + $i * $slot2 + $slot2 / 2 }}" y="{{ $h - 8 }}" class="tick" text-anchor="middle">{{ $row['label'] }}</text>
@endforeach
	</svg>
@endif
	</div></div>
</div>
