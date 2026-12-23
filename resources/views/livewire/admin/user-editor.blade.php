{{--
    Nuovo utente e modifica: chi è, che cosa può fare, quali progetti vede, come entra.
    A destra il riepilogo in parole di quello che si sta per salvare.
--}}
@php($creating = $userId === null || $justCreated)
<x-admin.page active="users" :back="[route('admin.users'), __('Torna agli utenti')]"
	:title="$creating ? ($plainPassword !== null ? __('Utente creato') : __('Nuovo utente')) : ($user->name !== '' ? $user->name : $user->username)"
	:description="$creating ? ($plainPassword !== null ? null : __('Compila dall\'alto in basso: il riepilogo ti dice in parole semplici che cosa succederà.')) : $user->username.' · '.($lastLogin !== null ? __('ultimo accesso :when', ['when' => $lastLogin]) : __('non è ancora entrato'))">

@if ($notice !== '')
	<div class="alert alert-{{ $noticeKind }}" role="status">{{ $notice }}</div>
@endif

@if ($plainPassword !== null)
	@include('livewire.admin.people.credentials')
@endif

@if (! $justCreated || $plainPassword === null)
<form id="edit-user-form" wire:submit="save" class="adm-stack" autocomplete="off">
	<div class="people-layout">
		<div class="adm-stack">
			<x-admin.card :title="__('Chi è')" icon="fa-user">
				<div class="adm-form people-form">
					<x-admin.field :label="__('Nome e cognome (o azienda)')" for="u-name" :required="$creating" error="name">
						<input id="u-name" type="text" maxlength="255" wire:model.live.blur="name" autocomplete="off">
					</x-admin.field>
					<x-admin.field :label="__('Nome utente')" for="u-username" required error="username" :hint="$creating ? __('Lo usa per entrare. Lo proponiamo dal nome, puoi cambiarlo.') : __('Lo usa per entrare.')">
						<input id="u-username" type="text" maxlength="50" wire:model.live.blur="username" autocomplete="off" spellcheck="false">
					</x-admin.field>
					<x-admin.field label="Email" for="u-email" required error="email" :hint="__('Per gli avvisi e per entrare al posto del nome utente.')" wide>
						<input id="u-email" type="email" maxlength="255" wire:model.live.blur="email" autocomplete="off">
					</x-admin.field>
				</div>
			</x-admin.card>

			<x-admin.card :title="__('Che cosa può fare')" icon="fa-key">
				<div class="adm-stack">
					<div class="adm-field" role="radiogroup" aria-labelledby="u-kind-label">
						<span class="adm-field-label" id="u-kind-label">{{ __('Tipo di utente') }}</span>
						<div class="adm-choices">
							<label class="adm-choice">
								<input type="radio" name="kind" value="client" wire:click="applyType('client')" @checked(! $allProjects)>
								<span><strong>{{ __('Cliente') }}</strong><small>{{ __('Vede solo i progetti che scegli qui sotto.') }}</small></span>
							</label>
							<label class="adm-choice">
								<input type="radio" name="kind" value="internal" wire:click="applyType('internal')" @checked($allProjects)>
								<span><strong>{{ __('Interno') }}</strong><small>{{ __('È del tuo gruppo: vede tutti i progetti, anche quelli futuri.') }}</small></span>
							</label>
						</div>
					</div>
					<div @class(['adm-field', 'has-error' => $errors->has('role')]) role="radiogroup" aria-labelledby="u-role-label">
						<span class="adm-field-label" id="u-role-label">{{ __('Ruolo') }}</span>
						<div class="adm-choices people-roles">
@foreach ($roles as $item)
							<label class="adm-choice" wire:key="role-{{ $item['key'] }}">
								<input type="radio" name="role" value="{{ $item['key'] }}" wire:model.live="role" @disabled(! $item['allowed'])>
								<span><strong>{{ $item['label'] }}</strong><small>{{ $item['allowed'] ? $item['description'] : __('Ha più permessi di te: non puoi assegnarlo.') }}</small></span>
							</label>
@endforeach
						</div>
						@error('role') <span class="field-error" role="alert">{{ $message }}</span> @enderror
					</div>
					<details class="people-details">
						<summary>{{ __('Vedi tutti i permessi di «:role»', ['role' => \App\Support\Roles::label($role)]) }}</summary>
						<div class="people-permissions">
@foreach ($permissions as $group => $items)
							<div>
								<strong>{{ $group }}</strong>
								<ul>
@foreach ($items as $item)
									<li @class(['is-granted' => $item['granted']])><i class="fa {{ $item['granted'] ? 'fa-check' : 'fa-minus' }}" aria-hidden="true"></i><span><span class="sr-only">{{ $item['granted'] ? __('Sì:') : 'No:' }}</span> {{ $item['label'] }}</span></li>
@endforeach
								</ul>
							</div>
@endforeach
						</div>
					</details>
				</div>
			</x-admin.card>

			@include('livewire.admin.people.access')

			@include('livewire.admin.people.entry')
		</div>

		<aside class="people-aside" aria-label="{{ __('Riepilogo') }}">
			<x-admin.card :title="__('In parole semplici')" icon="fa-comment-o">
				<div class="people-summary" aria-live="polite">
					<p>{{ $summary['sentence'] }}</p>
@if ($summary['projects'] !== [])
					<ul>
@foreach (array_slice($summary['projects'], 0, 8) as $line)
						<li><strong>{{ $line['name'] }}</strong><span>{{ $line['limits'] }}</span></li>
@endforeach
					</ul>
@if (count($summary['projects']) > 8)
					<p class="adm-hint">{{ __('e altri :summary progetti.', ['summary' => count($summary['projects']) - 8]) }}</p>
@endif
@endif
@foreach ($summary['warnings'] as $warning)
					<p class="people-warning"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i><span>{{ $warning }}</span></p>
@endforeach
				</div>
			</x-admin.card>
		</aside>
	</div>

	<div class="adm-savebar">
@if ($errors->any())
		<span class="adm-savebar-text field-error" role="alert">{{ __('Non salvato. :first', ['first' => $errors->first()]) }}</span>
@else
		<span class="adm-savebar-text">{{ $creating ? ($delivery === 'invite' && $isActive ? __('Alla creazione parte l\'email di invito.') : __('Potrai cambiare tutto anche dopo.')) : __('Le modifiche valgono dopo il salvataggio.') }}</span>
@endif
		<a class="btn btn-white" href="{{ route('admin.users') }}">{{ __('Annulla') }}</a>
		<button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">{{ $creating ? __('Crea utente') : __('Salva modifiche') }}</button>
	</div>
</form>
@endif
</x-admin.page>
