{{-- Come entra: alla creazione si sceglie la consegna, in modifica si reimposta l'accesso. --}}
<x-admin.card :title="__('Come entra')" icon="fa-sign-in">
	<div class="adm-stack">
@if ($creating)
		<div class="adm-field" role="radiogroup" aria-labelledby="u-delivery-label">
			<span class="adm-field-label" id="u-delivery-label">{{ __('Prima password') }}</span>
			<div class="adm-choices">
				<label class="adm-choice">
					<input type="radio" name="delivery" wire:model.live="delivery" value="invite">
					<span><strong>{{ __('Mandagli un invito') }}</strong><small>{{ $email !== '' ? __('Riceve un\'email a :email con un link e sceglie lui la password.', ['email' => $email]) : __('Riceve un\'email con un link e sceglie lui la password.') }}</small></span>
				</label>
				<label class="adm-choice">
					<input type="radio" name="delivery" wire:model.live="delivery" value="show">
					<span><strong>{{ __('Genera una password') }}</strong><small>{{ __('Te la mostriamo una volta: la comunichi tu.') }}</small></span>
				</label>
				<label class="adm-choice">
					<input type="radio" name="delivery" wire:model.live="delivery" value="manual">
					<span><strong>{{ __('La scrivo io') }}</strong><small>{{ __('Dovrà cambiarla al primo accesso.') }}</small></span>
				</label>
			</div>
		</div>
@if ($delivery === 'manual')
		<x-admin.field :label="__('Password')" for="u-password" required error="password" hint="Almeno 12 caratteri." class="people-narrow">
			<input id="u-password" type="password" maxlength="255" wire:model="password" autocomplete="new-password">
		</x-admin.field>
@endif
@else
		<ul class="people-actions">
			<li>
				<div><strong>{{ __('Manda un link per scegliere la password') }}</strong><small>{{ __('Arriva a :email. Quella attuale vale finché non ne sceglie una nuova; allora si revocano anche le sue chiavi AI/API.', ['email' => $user->email]) }}</small></div>
				<button type="button" class="btn btn-white" wire:click="sendInvite" wire:loading.attr="disabled" wire:target="sendInvite" wire:confirm="{{ __('Mandare a :email un link per scegliere una nuova password?', ['email' => $user->email]) }}">{{ __('Manda il link') }}</button>
			</li>
			<li>
				<div><strong>{{ __('Genera una password nuova') }}</strong><small>{{ __('Te la mostriamo una volta. Quella attuale smette subito di funzionare.') }}</small></div>
				<button type="button" class="btn btn-white" wire:click="resetPassword" wire:loading.attr="disabled" wire:target="resetPassword" wire:confirm="{{ __('Generare una nuova password per :user? Quella attuale smette subito di funzionare le sue sessioni aperte si chiudono e le sue chiavi AI/API vengono revocate.', ['user' => $user->name]) }}">{{ __('Genera') }}</button>
			</li>
			<li>
				<div><strong>{{ __('Verifica in due passaggi') }}</strong><small>{{ $user->two_factor_confirmed_at !== null ? __('Attiva. Azzerala se ha perso il telefono.') : __('Non attiva. La attiva l\'utente dal suo account.') }}</small></div>
@if ($user->two_factor_confirmed_at !== null)
				<button type="button" class="btn btn-danger" wire:click="resetTwoFactor" wire:confirm="{{ __('Azzerare la verifica in due passaggi di :user? Entrerà con la sola password finché non la riattiva.', ['user' => $user->name]) }}">{{ __('Azzera') }}</button>
@else
				<span class="adm-badge">{{ __('Non attiva') }}</span>
@endif
			</li>
		</ul>
		<details class="people-details" @if ($errors->has('password')) open @endif>
			<summary>{{ __('Scrivi tu una password') }}</summary>
			<x-admin.field :label="__('Nuova password')" for="u-password" error="password" :hint="__('Almeno 12 caratteri. Vale dopo «Salva modifiche»: chiude le sue sessioni, revoca le sue chiavi AI/API e dovrà cambiarla al prossimo accesso. Lascia vuoto per non cambiarla.')" class="people-narrow">
				<input id="u-password" type="password" maxlength="255" wire:model="password" autocomplete="new-password">
			</x-admin.field>
		</details>
@endif
		<div class="people-active">
			<x-admin.switch :label="__('Può entrare')" :hint="$isSelf ? __('Non puoi disattivare la tua utenza.') : ($isActive ? __('Spegnilo per bloccare subito l\'accesso: anomalie e note restano, e puoi riattivarlo quando vuoi.') : __('Disattivato: non può entrare e non riceve avvisi. Le sue anomalie e note restano.'))" wire:model.live="isActive" :disabled="$isSelf" />
			@error('isActive') <span class="field-error" role="alert">{{ $message }}</span> @enderror
		</div>
	</div>
</x-admin.card>
