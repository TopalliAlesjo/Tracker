{{-- Ultimo passo per chi arriva dal vecchio tracker: lo esegue lo scheduler, la pagina si aggiorna da sola. --}}
@php($status = $importStale ? 'stale' : ($import['status'] ?? 'pending'))
@if ($status === 'done' || $status === 'skipped')
	<x-admin.card :title="__('Tracker è pronto')" icon="fa-check-circle" wire:key="import-done">
@if ($canManageImport)
		@include('livewire.install.import-report')
@else
		<p>{{ __('L\'importazione è finita.') }}</p>
@endif
		<x-slot:footer><a class="btn btn-primary" href="{{ route('home') }}">{{ __('Entra in Tracker') }}</a>
@if ($canManageImport)
			<span class="adm-hint">{{ __('Ritrovi questo resoconto in Gestisci → Stato.') }}</span>
@endif
		</x-slot:footer>
	</x-admin.card>
@elseif ($status === 'pending' || $status === 'running')
	<x-admin.card :title="__('Importazione dal vecchio tracker')" icon="fa-download" wire:key="import-running" :description="__('Puoi chiudere la pagina: continua da sola. Tracker si apre a tutti quando ha finito, così nessun numero di anomalia si sovrappone.')">
		<div class="adm-stack" wire:poll.3s>
			<p role="status"><i class="fa fa-refresh fa-spin" aria-hidden="true"></i> <strong>{{ $status === 'pending' ? __('In attesa di partire (al massimo un minuto)…') : $import['phase'] }}</strong></p>
@if ($canManageImport && $import['counts'] !== [])
			<ul class="wf-counts">
@foreach ($import['counts'] as $label => $count)
				<li><strong>{{ \App\Support\Locales::number($count) }}</strong> {{ __($label) }}</li>
@endforeach
			</ul>
@endif
@if ($status === 'pending' && $canManageImport)
			<details class="sys-raw"><summary>{{ __('Non parte?') }}</summary>
				<p>{{ __('La avvia il servizio «scheduler». Se è fermo, avvialo oppure esegui a mano sul server:') }}</p>
				<code>{{ __('php artisan tracker:import-pending') }}</code>
			</details>
@endif
		</div>
@if ($status === 'pending' && $canManageImport)
		<x-slot:footer><button type="button" class="btn btn-white" wire:click="skipImport" wire:confirm="{{ __('Aprire Tracker senza importare nulla dal vecchio tracker?') }}">{{ __('Rinuncia all\'import') }}</button></x-slot:footer>
@endif
	</x-admin.card>
@elseif (! $canManageImport)
	<x-admin.card :title="__('L\'importazione si è fermata')" icon="fa-exclamation-triangle" wire:key="import-login">
		<p>{{ __('Entra come amministratore per vedere l\'errore e riprovare.') }}</p>
		<x-slot:footer><a class="btn btn-primary" href="{{ route('login') }}">{{ __('Accedi') }}</a></x-slot:footer>
	</x-admin.card>
@else
	<form wire:submit="retryImport" novalidate wire:key="import-failed">
		<x-admin.card :title="__('L\'importazione si è fermata')" icon="fa-exclamation-triangle" :description="__('Il vecchio tracker non è stato modificato. Riprovando si aggiorna quanto già copiato, senza duplicati.')">
			<div class="adm-stack">
				<div class="alert alert-danger" role="alert">{{ $importStale ? __('Nessun progresso da più di 15 minuti: probabilmente il processo è stato interrotto.') : $import['error'] }}</div>
				@include('livewire.install.legacy-fields')
			</div>
			<x-slot:footer>
				<button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Riprova') }}</button>
				<button type="button" class="btn btn-white" wire:click="skipImport" wire:confirm="{{ __('Aprire Tracker con quello che è stato copiato finora? L\'import non si potrà più finire da qui.') }}">{{ __('Apri Tracker senza finire') }}</button>
			</x-slot:footer>
		</x-admin.card>
	</form>
@endif
