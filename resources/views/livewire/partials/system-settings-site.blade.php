{{-- Indirizzo, fuso orario e lingua (trait EditsSystemSettings). --}}
<div class="adm-form">
	<x-admin.field :label="__('Indirizzo pubblico')" for="siteUrl" error="siteUrl" :hint="__('Per esempio https://tracker.azienda.it. Se è sbagliato non si riesce a entrare.')" required wide>
		<input id="siteUrl" type="url" maxlength="200" wire:model.live.blur="siteUrl" autocomplete="off" spellcheck="false">
	</x-admin.field>
@if (str_starts_with($siteUrl, 'http://'))
	<div class="alert alert-warning adm-field is-wide">{{ __('Senza HTTPS le password viaggiano in chiaro: va bene per una prova, non per l\'uso vero.') }}</div>
@elseif (str_starts_with($siteUrl, 'https://'))
	<p class="adm-secure adm-field is-wide"><span><i class="fa fa-lock" aria-hidden="true"></i> {{ __('Collegamento protetto con HTTPS') }}</span></p>
@endif
	<x-admin.field :label="__('Fuso orario')" for="timezone" error="timezone" :hint="__('Per le date mostrate; ogni utente può scegliere il suo.')" required>
		<select id="timezone" wire:model="timezone" data-ui-search="false">
@foreach ($timezones as $zone)
			<option value="{{ $zone }}">{{ $zone }}</option>
@endforeach
		</select>
	</x-admin.field>
	<x-admin.field :label="__('Lingua')" for="language" error="language" :hint="__('Quella predefinita, anche per le email; ogni utente può scegliere la sua.')" required>
		<select id="language" wire:model="language" data-ui-search="false">
@foreach (\App\Support\Locales::all() as $code => $name)
			<option value="{{ $code }}" lang="{{ $code }}">{{ $name }}</option>
@endforeach
		</select>
	</x-admin.field>
</div>
