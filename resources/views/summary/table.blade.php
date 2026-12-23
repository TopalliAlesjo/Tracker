{{-- summary_print_by_* : tabella aperto / risolto / chiuso / totale / tasso / rapporto. --}}
@php
    $link = fn (array $criteria, int $count, bool $openOnly) => $count > 0
        ? '<a class="subtle" href="'.e(route('tickets.index', ['temporary' => 'y'] + $criteria + ['status' => $openOnly ? $openStatus : [0]])).'">'.$count.'</a>'
        : (string) $count;
    $grand = max(1, $summary->total());
@endphp
	<div class="space-10"></div>
	<div class="widget-box table-responsive">
		<table class="table table-hover table-bordered table-condensed table-striped">
		<thead>
			<tr>
				<th class="{{ $headClass ?? 'width-35' }}">{{ $heading }}</th>
				<th class="align-right">{{ __('aperto') }}</th><th class="align-right">{{ __('risolto') }}</th><th class="align-right">{{ __('chiuso') }}</th><th class="align-right">{{ __('totale') }}</th><th class="align-right">{{ __('tasso di soluzione') }}</th><th class="align-right">{{ __('rapporto') }}</th>			</tr>
		</thead>
		@foreach ($rows as $row)<tr><td class="width50">@if (isset($row['user_id']))<a class="subtle" href="{{ route('tickets.index', ['temporary' => 'y', 'reporter_id' => [$row['user_id']], 'handler_id' => [$row['user_id']], 'note_user_id' => [$row['user_id']], 'status' => [0], 'match_type' => 1]) }}">{{ $row['label'] }}</a>@else{{ $row['label'] }}@endif</td><td class="width12 align-right">{!! $row['open'] === null ? '-' : $link($row['criteria'], $row['open'], true) !!}</td><td class="width12 align-right">{{ $row['resolved'] ?? '-' }}</td><td class="width12 align-right">{{ $row['closed'] ?? '-' }}</td><td class="width12 align-right">{!! $link($row['criteria'], $row['total'], false) !!}</td><td class="width12 align-right">{{ $row['open'] === null || $row['resolved'] === null ? '-' : \App\Support\Locales::number(($row['resolved'] + $row['closed']) * 100 / max(1, $row['total']), 1).'%' }}</td><td class="width12 align-right">{{ \App\Support\Locales::number($row['total'] * 100 / $grand, 1) }}%</td></tr>@endforeach	</table>
	</div>
