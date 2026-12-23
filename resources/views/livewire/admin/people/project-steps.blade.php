{{-- Passi consigliati subito dopo la creazione. --}}
<x-admin.card :title="__('E adesso?')" icon="fa-flag-o" :description="__('Il progetto è già utilizzabile. Questi passi lo rendono più comodo.')">
	<x-slot:actions><button type="button" class="btn btn-white" wire:click="dismissSteps">{{ __('Ho capito') }}</button></x-slot:actions>
	<ol class="people-steps">
		<li><div><strong>{{ __('Aggiungi le categorie') }}</strong><small>{{ __('Dicono di che cosa parla un\'anomalia, per esempio «Accesso» o «Pagamenti».') }}</small></div><button type="button" class="btn btn-white" wire:click="showTab('categories')">{{ __('Categorie') }}</button></li>
		<li><div><strong>{{ __('Aggiungi le versioni') }}</strong><small>{{ __('Per sapere dove si trova un problema e in quale rilascio viene corretto.') }}</small></div><button type="button" class="btn btn-white" wire:click="showTab('versions')">{{ __('Versioni') }}</button></li>
@can('users.manage')
		<li><div><strong>{{ __('Dai accesso ai clienti') }}</strong><small>{{ __('Gli interni lo vedono già. Ai clienti lo assegni dalla loro scheda.') }}</small></div><a class="btn btn-white" href="{{ route('admin.users', ['type' => 'client']) }}">{{ __('Clienti') }}</a></li>
@endcan
	</ol>
</x-admin.card>
