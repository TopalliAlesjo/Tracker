{{-- Gestisci → Impostazioni: indirizzo, fuso orario, email. --}}
<x-admin.page active="settings" :title="__('Impostazioni')" :description="__('I valori scelti durante l\'installazione: indirizzo, lingua, fuso orario e server di posta.')">
@if ($fromEnv)
	<div class="alert alert-warning">{{ __('Nel file .env c\'è') }} <code>TRACKER_SETTINGS_FROM_ENV=true</code>{{ __(': quello che salvi qui resta in sospeso finché non la togli.') }}</div>
@endif
	<form wire:submit="saveSite" novalidate>
		<x-admin.card :title="__('Indirizzo e orario')" icon="fa-globe">
@if (session('site-status'))
			<div class="alert alert-success" role="status">{{ session('site-status') }}</div>
@endif
			@include('livewire.partials.system-settings-site')
			<x-slot:footer><button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Salva') }}</button></x-slot:footer>
		</x-admin.card>
	</form>
	<form wire:submit="saveMail" novalidate>
		<x-admin.card title="Email" icon="fa-envelope-o" :description="__('Prima di salvare, Tracker prova a collegarsi al server.')">
@if (session('mail-status'))
			<div class="alert alert-success" role="status">{{ session('mail-status') }}</div>
@endif
			<div class="adm-stack">@include('livewire.partials.system-settings-mail')</div>
			<x-slot:footer>
				<button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Salva') }}</button>
@if ($mailMode !== 'none')
				<button type="button" class="btn btn-white" wire:click="testMail" wire:loading.attr="disabled">{{ __('Invia una prova a :email', ['email' => auth()->user()->email]) }}</button>
@endif
			</x-slot:footer>
		</x-admin.card>
	</form>
</x-admin.page>
