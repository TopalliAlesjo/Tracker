{{-- Password generata: si vede una sola volta, con i pulsanti per copiarla. --}}
<section class="adm-card people-credentials" role="status">
	<div class="adm-card-body adm-stack">
		<div>
			<h2><i class="fa fa-key" aria-hidden="true"></i> {{ __('Copia la password adesso: non la rivedrai più') }}</h2>
			<p class="adm-hint">{{ __('Comunicala a :name. Al primo accesso dovrà sceglierne una sua.', ['name' => $name]) }}</p>
		</div>
		<dl>
			<div>
				<dt>{{ __('Nome utente') }}</dt>
				<dd><code id="new-username">{{ $user?->username }}</code><button type="button" class="btn btn-white" data-copy="#new-username"><i class="fa fa-clipboard" aria-hidden="true"></i> {{ __('Copia') }}</button></dd>
			</div>
			<div>
				<dt>{{ __('Password') }}</dt>
				<dd><code id="new-password">{{ $plainPassword }}</code><button type="button" class="btn btn-primary" data-copy="#new-password"><i class="fa fa-clipboard" aria-hidden="true"></i> {{ __('Copia') }}</button></dd>
			</div>
		</dl>
	</div>
	<footer class="adm-card-foot">
		<button type="button" class="btn btn-white" wire:click="dismissPassword">{{ $justCreated ? __('Fatto, apri la scheda') : __('Fatto, nascondila') }}</button>
@if ($justCreated)
		<a class="btn btn-white" href="{{ route('admin.users.create') }}">{{ __('Crea un altro utente') }}</a>
@endif
	</footer>
</section>
