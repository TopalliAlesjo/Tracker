{{-- Cambio obbligatorio della password al primo accesso (solo Tracker), con i componenti del vecchio tracker. --}}
<div class="col-md-12 col-xs-12">
<div class="space-10"></div>
<form wire:submit="save">
<div class="widget-box widget-color-blue2">
	<div class="widget-header widget-header-small">
		<h4 class="widget-title lighter">
			<i class="fa fa-key ace-icon" ></i>			{{ __('Scegli la tua password') }}		</h4>
	</div>
	<div class="widget-body">
		<div class="widget-main no-padding">
			<div class="table-responsive">
				<table class="table table-bordered table-condensed table-striped">
					<tr><td colspan="2">{{ __('La password che hai ricevuto è temporanea: scegline una tua prima di continuare. Almeno 12 caratteri.') }}
						<input type="text" autocomplete="username" value="{{ auth()->user()->username }}" hidden readonly></td></tr>
					<tr>
						<td class="category"><span class="required">*</span> <label for="cp-new">{{ __('Nuova password') }}</label></td>
						<td><input id="cp-new" type="password" class="input-sm" size="32" wire:model="newPassword" autocomplete="new-password" autofocus>
							@error('newPassword') <span class="field-error">{{ $message }}</span> @enderror</td>
					</tr>
					<tr>
						<td class="category"><span class="required">*</span> <label for="cp-confirm">{{ __('Conferma password') }}</label></td>
						<td><input id="cp-confirm" type="password" class="input-sm" size="32" wire:model="newPasswordConfirmation" autocomplete="new-password"></td>
					</tr>
				</table>
			</div>
		</div>
		<div class="widget-toolbox padding-8 clearfix">
			<span class="required pull-right"> {{ __('* obbligatorio') }}</span>
			<input type="submit" class="btn btn-primary btn-white btn-round" value="{{ __('Aggiorna utente') }}" />
		</div>
	</div>
</div>
</form>
</div>
