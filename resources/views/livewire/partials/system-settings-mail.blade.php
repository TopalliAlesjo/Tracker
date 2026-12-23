{{-- Server di posta (trait EditsSystemSettings). $testTo: a chi arriva la prova. --}}
<div class="adm-form">
	<div class="adm-field is-wide">
		<x-admin.switch :label="__('Tracker invia email')" :hint="__('Inviti ai nuovi utenti, recupero della password, avvisi e riepiloghi sulle anomalie.')" :checked="$mailMode !== 'none'" wire:click="toggleMail($event.target.checked)" />
	</div>
@if ($envSendsMail && $mailMode !== 'none')
	<x-admin.field :label="__('Con quale server')" error="mailMode" wide>
		<div class="adm-choices">
			<label class="adm-choice"><input type="radio" name="mailMode" value="env" wire:model.live="mailMode"><span><strong>{{ __('Quello già configurato') }}</strong><small>{{ __('Le voci MAIL_* nel file .env.') }}</small></span></label>
			<label class="adm-choice"><input type="radio" name="mailMode" value="smtp" wire:model.live="mailMode"><span><strong>{{ __('Un altro server SMTP') }}</strong><small>{{ __('Lo indichi qui sotto.') }}</small></span></label>
		</div>
	</x-admin.field>
@endif
@if ($mailMode === 'none')
	<div class="alert alert-warning adm-field is-wide">{{ __('Spente: niente inviti, «Password dimenticata» né avvisi. Le puoi accendere in qualunque momento da Gestisci → Impostazioni.') }}</div>
@elseif ($mailMode === 'smtp')
	<x-admin.field :label="__('Server SMTP')" for="mailHost" error="mailHost" required><input id="mailHost" type="text" wire:model="mailHost" placeholder="{{ __('smtp.azienda.it') }}" autocomplete="off"></x-admin.field>
	<x-admin.field :label="__('Cifratura')" for="mailEncryption" error="mailEncryption" required>
		<select id="mailEncryption" wire:model.live="mailEncryption" data-ui-search="false">
			<option value="starttls">{{ __('STARTTLS (di solito porta 587)') }}</option>
			<option value="tls">{{ __('TLS / SSL (di solito porta 465)') }}</option>
			<option value="none">{{ __('Nessuna (solo in rete locale)') }}</option>
		</select>
	</x-admin.field>
	<x-admin.field :label="__('Porta')" for="mailPort" error="mailPort" required><input id="mailPort" type="text" inputmode="numeric" wire:model="mailPort"></x-admin.field>
	<x-admin.field :label="__('Nome utente')" for="mailUsername" error="mailUsername" :hint="__('Vuoto se il server non chiede l\'accesso.')"><input id="mailUsername" type="text" wire:model="mailUsername" autocomplete="off"></x-admin.field>
	<x-admin.field :label="__('Password')" for="mailPassword" error="mailPassword" :hint="$mailSecret !== '' ? __('Già inserita: lascia vuoto per tenerla.') : __('Viene salvata cifrata.')"><input id="mailPassword" type="password" wire:model="mailPassword" autocomplete="new-password"></x-admin.field>
	<x-admin.field :label="__('Email del mittente')" for="mailFromAddress" error="mailFromAddress" :hint="__('Il server deve permettere di spedire da questo indirizzo.')" required><input id="mailFromAddress" type="email" wire:model="mailFromAddress" autocomplete="off"></x-admin.field>
	<x-admin.field :label="__('Nome del mittente')" for="mailFromName" error="mailFromName" required><input id="mailFromName" type="text" wire:model="mailFromName" autocomplete="off"></x-admin.field>
@endif
</div>
@if ($mailTested !== '')
<div class="alert alert-success" role="status">{{ __('Email di prova spedita a :mailTested: controlla che sia arrivata, anche nella posta indesiderata.', ['mailTested' => $mailTested]) }}</div>
@endif
@error('mail') <div class="alert alert-danger" role="alert">{{ $message }}</div> @enderror
