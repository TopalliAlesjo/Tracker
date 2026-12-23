{{-- Collegamento al database del vecchio tracker: passo «Dati» e nuovo tentativo di import. --}}
<div class="adm-form">
	<x-admin.field :label="__('Server del database')" for="legacyHost" error="legacyHost" :hint="__('Dal config_inc.php del vecchio tracker: $g_hostname. Con Docker, per un database su questo computer: host.docker.internal.')" required><input id="legacyHost" type="text" wire:model="legacyHost" autocomplete="off"></x-admin.field>
	<x-admin.field :label="__('Porta')" for="legacyPort" error="legacyPort" required><input id="legacyPort" type="text" inputmode="numeric" wire:model="legacyPort"></x-admin.field>
	<x-admin.field :label="__('Nome del database')" for="legacyDatabase" error="legacyDatabase" hint="$g_database_name" required><input id="legacyDatabase" type="text" wire:model="legacyDatabase" autocomplete="off"></x-admin.field>
	<x-admin.field :label="__('Nome utente')" for="legacyUsername" error="legacyUsername" :hint="__('$g_db_username. Basta un utente con il solo permesso SELECT.')" required><input id="legacyUsername" type="text" wire:model="legacyUsername" autocomplete="off"></x-admin.field>
	<x-admin.field :label="__('Password')" for="legacyPassword" error="legacyPassword" :hint="$legacySecret !== '' ? __('Già inserita: lascia vuoto per tenerla.') : __('Salvata cifrata e cancellata a import finito.')"><input id="legacyPassword" type="password" wire:model="legacyPassword" autocomplete="new-password"></x-admin.field>
	<x-admin.field :label="__('Cartella degli allegati')" for="legacyFiles" error="legacyFiles" :hint="__('Solo se il vecchio tracker li salva su disco: il percorso della cartella (o di una copia) sul server di Tracker.')"><input id="legacyFiles" type="text" wire:model="legacyFiles" placeholder="/percorso/allegati" autocomplete="off"></x-admin.field>
</div>
@error('legacy') <div class="alert alert-danger" role="alert">{{ $message }}</div> @enderror
