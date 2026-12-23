{{-- Resoconto dell'import ($import = App\Support\Import\LegacyImport::state()). --}}
<div class="adm-stack">
	<p>{{ ['done' => __('Completato'), 'skipped' => __('Interrotto dall\'amministratore: potrebbe mancare qualcosa'), 'running' => __('In corso'), 'pending' => __('In attesa'), 'failed' => __('Non riuscito')][$import['status']] ?? '' }}, {{ \Illuminate\Support\Carbon::parse($import['updated_at'])->timezone(config('tracker.general.timezone'))->format('d/m/Y H:i') }}.</p>
@if ($import['counts'] !== [])
	<ul class="wf-counts">
@foreach ($import['counts'] as $label => $count)
		<li><strong>{{ \App\Support\Locales::number($count) }}</strong> {{ __($label) }}</li>
@endforeach
	</ul>
@endif
@if ($import['warnings'] !== [])
	<details class="sys-raw" @if ($import['warnings_total'] <= 5) open @endif>
		<summary>{{ $import['warnings_total'] === 1 ? __('Un avviso da controllare') : __(':count avvisi da controllare', ['count' => $import['warnings_total']]) }}</summary>
		<ul>
@foreach ($import['warnings'] as $warning)
			<li>{{ $warning }}</li>
@endforeach
@if ($import['warnings_total'] > count($import['warnings']))
			<li>{{ __('…e altri :import.', ['import' => $import['warnings_total'] - count($import['warnings'])]) }}</li>
@endif
		</ul>
	</details>
@endif
</div>
