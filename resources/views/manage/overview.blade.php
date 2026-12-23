{{-- manage_overview_page.php: cosa sistemare, numeri, sezioni e primi passi. --}}
@extends('layouts.app')

@section('content')
<x-admin.page active="overview" :title="__('Gestisci')" :description="__('Da qui si decide come funziona :config: chi può entrare, su quali progetti si lavora e come avanza un\'anomalia.', ['config' => config('app.name')])">

@if ($guide !== [])
	<x-admin.card :title="__('Per iniziare')" icon="fa-flag-checkered" :description="__('Che cosa preparare prima di usare Tracker con gli altri. Si spuntano da sole e questo riquadro sparisce quando hai finito.')" :count="__(':shown di :found', ['shown' => count(array_filter($guide, fn ($s) => $s['done'])), 'found' => count($guide)])">
		<ol class="sys-steps">
@foreach ($guide as $step)
			<li @class(['is-done' => $step['done']])>
				<span class="sys-step-mark" aria-hidden="true">@if ($step['done'])<i class="fa fa-check"></i>@else{{ $loop->iteration }}@endif</span>
				<div class="sys-step-text"><strong>{{ $step['title'] }}@if ($step['done'])<span class="sr-only"> {{ __('(fatto)') }}</span>@endif</strong><span>{{ $step['text'] }}</span></div>
@unless ($step['done'])
				<a class="btn btn-white btn-sm" href="{{ $step['url'] }}">{{ $step['action'] }}</a>
@endunless
			</li>
@endforeach
		</ol>
	</x-admin.card>
@endif

@if ($todo !== [])
	<x-admin.card :title="__('Da sistemare')" icon="fa-exclamation-triangle" :count="count($todo)" flush>
		<ul class="sys-rows">
@foreach ($todo as $item)
			<li>
				<span @class(['adm-badge', 'is-bad' => $item['level'] === 'error', 'is-warn' => $item['level'] !== 'error'])>{{ $item['level'] === 'error' ? __('Problema') : __('Attenzione') }}</span>
				<div class="sys-row-text"><strong>{{ $item['title'] }}</strong><span>{{ $item['text'] }}</span></div>
				<a class="btn btn-white btn-sm" href="{{ $item['url'] }}">{{ $item['action'] }}</a>
			</li>
@endforeach
		</ul>
	</x-admin.card>
@else
	<div class="sys-ok" role="status"><i class="fa fa-check-circle" aria-hidden="true"></i><div><strong>{{ __('Tutto a posto') }}</strong><span>{{ __('Nessun problema da sistemare nelle sezioni che gestisci.') }}</span></div></div>
@endif

	<div class="sys-numbers">
@foreach ($numbers as $number)
@if ($number['url'])
		<a class="sys-number" href="{{ $number['url'] }}">
@else
		<div class="sys-number">
@endif
			<i class="fa {{ $number['icon'] }}" aria-hidden="true"></i>
			<span><strong>{{ $number['value'] }}</strong><span>{{ $number['label'] }}</span></span>
@if ($number['url'])
		</a>
@else
		</div>
@endif
@endforeach
	</div>

	<div class="sys-sections">
@foreach ($sections as $section)
		<a class="sys-section" href="{{ $section['url'] }}">
			<span class="sys-section-head"><i class="fa {{ $section['icon'] }}" aria-hidden="true"></i><strong>{{ $section['title'] }}</strong>@if ($section['now'] !== '')<span class="adm-badge">{{ $section['now'] }}</span>@endif</span>
			<span class="sys-section-text">{{ $section['text'] }}</span>
			<span class="sys-section-go">{{ $section['action'] }} <i class="fa fa-arrow-right" aria-hidden="true"></i></span>
		</a>
@endforeach
	</div>

	<details class="sys-details">
		<summary>{{ __('Informazioni sul sito') }}</summary>
		<dl class="sys-facts">
@foreach ($info as $label => $value)
			<div><dt>{{ __($label) }}</dt><dd>{{ $value }}</dd></div>
@endforeach
		</dl>
	</details>
</x-admin.page>
@endsection
