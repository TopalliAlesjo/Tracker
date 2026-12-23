{{-- account_page.php --}}
@extends('layouts.app')

@section('content')
@include('account.tabs', ['active' => 'account'])
<div class="col-md-12 col-xs-12">
	<div class="space-10"></div>
<div id="account-update-div" class="form-container">
	<form id="account-update-form" method="post" action="{{ route('account.update') }}">
<div class="widget-box widget-color-blue2">
	<div class="widget-header widget-header-small">
		<h4 class="widget-title lighter">
			<i class="fa fa-user ace-icon" ></i>			{{ __('Modifica account') }}		</h4>
	</div>
	<div class="widget-body">
		<div class="widget-main no-padding">
			<div class="table-responsive">
				<table class="table table-bordered table-condensed table-striped">
		<fieldset>
			@csrf
			<tr>
				<td class="category">
					{{ __('Nome utente') }}				</td>
				<td>
					{{ $user->username }}				</td>
			</tr>
			<tr>
				<td class="category">
					<label for="password-current">
						{{ __('Password attuale') }}					</label>
				</td>
				<td>
					<input id="password-current" name="password_current" type="password" class="input-sm"
							size="32" maxlength="1024" autocomplete="current-password" />
				</td>
			</tr>
			<tr>
				<td class="category">
					<label for="password">
						{{ __('Nuova password') }}					</label>
				</td>
				<td>
					<input id="password" name="password" type="password" class="input-sm"
							size="32" maxlength="1024" autocomplete="new-password" />
					<div class="small">{{ __('Lascia vuoto per non cambiarla. Cambiandola si chiudono le altre sessioni e si revocano le tue chiavi per assistenti AI e API.') }}</div>
				</td>
			</tr>
			<tr>
				<td class="category">
					<label for="password-confirm">
						{{ __('Conferma password') }}					</label>
				</td>
				<td>
					<input id="password-confirm" name="password_confirm" type="password" class="input-sm"
							size="32" maxlength="1024" autocomplete="new-password" />
				</td>
			</tr>
			<tr>
				<td class="category">
					Email				</td>
				<td>
				<div class=""><input class="input-sm" id="email-field" type="text" name="email" size="32" maxlength="255" value="{{ old('email', $user->email) }}" /></div>				</td>
			</tr>
			<tr><td class="category">{{ __('Nome vero') }}</td><td><input class="input-sm" id="realname" type="text" size="32" maxlength="255" name="realname" value="{{ old('realname', $user->name) }}" /></td>			</tr>
			<tr>
				<td class="category">
					{{ __('Livello di accesso') }}				</td>
				<td>
					{{ $globalRole }}				</td>
			</tr>
			<tr>
				<td class="category">
					{{ __('Livello di accesso al progetto') }}				</td>
				<td>
					{{ $projectRole }}				</td>
			</tr>
@if ($projects !== null)
			<tr>
				<td class="category">
					{{ __('Progetti assegnati') }}				</td>
				<td>
					@foreach ($projects as $project){{ $project->name }} [{{ \App\Support\Roles::label($project->pivot->role ?? $user->role) }}]@if (! $loop->last)<br />@endif @endforeach
				</td>
			</tr>
@endif
			<tr>
				<td class="category">
					{{ __('Feed RSS') }}				</td>
				<td>
					<a href="{{ $rssUrl }}"><i class="fa fa-rss orange ace-icon"></i> {{ __('Anomalie aggiornate') }}</a>
					<button type="submit" form="rss-reset" class="btn btn-xs btn-primary btn-white btn-round">{{ __('Nuova chiave') }}</button>
					<div class="small">{{ __('Chi conosce questo indirizzo vede le anomalie che vedi tu: non condividerlo.') }}</div>
				</td>
			</tr>
		</fieldset>
			</table>
		</div>
	</div>
			<div class="widget-toolbox padding-8 clearfix">
					<input type="submit" class="btn btn-primary btn-white btn-round" value="{{ __('Aggiorna utente') }}" />
		</div>
		</div>
</div>
	</form>
	<div class="space-10"></div>
	<form method="post" action="{{ route('account.absence') }}">
	@csrf
	<div class="widget-box widget-color-blue2">
		<div class="widget-header widget-header-small"><h4 class="widget-title lighter"><i class="fa fa-plane ace-icon"></i> {{ __('Assenza') }}</h4></div>
		<div class="widget-body"><div class="widget-main no-padding">
		<table class="table table-bordered table-condensed table-striped">
			<tr><td class="category width-30"><label for="absent_until">{{ __('Assente fino al') }}</label></td><td><input id="absent_until" type="date" name="absent_until" class="input-sm" value="{{ old('absent_until', $user->absent_until?->format('Y-m-d')) }}">@error('absent_until')<span class="field-error">{{ $message }}</span>@enderror <span class="small">{{ __('Vuoto = presente.') }}</span></td></tr>
			<tr><td class="category"><label for="substitute_id">{{ __('Sostituto') }}</label></td><td><select id="substitute_id" name="substitute_id" class="input-sm"><option value="">{{ __('(nessuno)') }}</option>@foreach ($substitutes as $candidate)<option value="{{ $candidate->id }}" @selected((int) old('substitute_id', $user->substitute_id) === $candidate->id)>{{ \App\Support\Ui\TicketUi::userOption($candidate) }}</option>@endforeach</select>@error('substitute_id')<span class="field-error">{{ $message }}</span>@enderror <span class="small">{{ __('Riceve le anomalie assegnate a te mentre sei assente.') }}</span></td></tr>
		</table>
		</div>
		<div class="widget-toolbox padding-8 clearfix"><input type="submit" class="btn btn-primary btn-white btn-round" value="{{ __('Salva assenza') }}"></div>
		</div>
	</div>
	</form>
	<form id="rss-reset" method="post" action="{{ route('account.rss.reset') }}" data-confirm="{{ __('Creare una nuova chiave RSS? L\'indirizzo attuale smetterà di funzionare.') }}">@csrf</form>
</div>
</div>
@endsection
