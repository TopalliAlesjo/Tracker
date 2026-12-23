{{-- account_prefs_page.php (account_prefs_inc.php) --}}
@extends('layouts.app')

@section('content')
@include('account.tabs', ['active' => 'prefs'])
<div class="col-md-12 col-xs-12">
<div class="space-10"></div>
<div class="widget-box widget-color-blue2">
	<div class="widget-header widget-header-small">
		<h4 class="widget-title lighter">
			<i class="fa fa-sliders ace-icon" ></i>			{{ __('Preferenze utente') }}		</h4>
	</div>
	<div class="widget-body">
		<div class="widget-main no-padding">
			<div id="account-prefs-update-div" class="form-container">
				<form id="account-prefs-update-form" method="post" action="{{ route('account.prefs.update') }}" class="form-inline">
					<fieldset>
						@csrf
						<div class="table-responsive">
	<table class="table table-bordered table-condensed table-striped">
	<tr>
		<td class="category">
			<label for="default-project-id">
				{{ __('Progetto di default') }}			</label>
		</td>
		<td>
			<select id="default-project-id" name="default_project" class="input-sm">
				<option value="0" @selected($prefs['default_project'] === 0)>{{ __('Tutti i progetti') }}</option>
				@foreach ($projects as [$project, $depth])<option value="{{ $project->id }}" @selected($prefs['default_project'] === $project->id)>{!! str_repeat('&nbsp;', 4 * $depth) !!}{{ $project->name }}</option>@endforeach
			</select>
		</td>
	</tr>
	<tr>
		<td class="category">
			<label for="refresh-delay">
				{{ __('Ritardo di refresh') }}			</label>
		</td>
		<td>
			<input id="refresh-delay" type="text" name="refresh_delay"
					class="input-sm" size="4" maxlength="4"
					value="{{ $prefs['refresh_delay'] }}"
			/>
			{{ __('minuti') }}		</td>
	</tr>
	<tr>
		<td class="category">
			<label for="redirect-delay">
				{{ __('Ritardo di reindirizzamento') }}			</label>
		</td>
		<td>
			<input id="redirect-delay" type="text" name="redirect_delay"
					class="input-sm" size="4" maxlength="3"
					value="{{ $prefs['redirect_delay'] }}" />
			{{ __('secondi') }}		</td>
	</tr>
	<tr>
		<td class="category">
			{{ __('Ordinamento attività') }}		</td>
		<td>
			<label for="bugnote-order-desc" class="inline padding-right-8">
				<input type="radio" class="ace input-sm"
						id="bugnote-order-desc" name="bugnote_order"
						value="DESC" @checked($prefs['bugnote_order'] === 'DESC') />
				<span class="lbl padding-6">{{ __('Cronologico inverso') }}</span>
			</label>
			<label for="bugnote-order-asc" class="inline padding-right-8">
				<input type="radio" class="ace input-sm"
						id="bugnote-order-asc" name="bugnote_order"
						value="ASC" @checked($prefs['bugnote_order'] === 'ASC') />
				<span class="lbl padding-6">{{ __('Cronologico') }}</span>
			</label>
		</td>
	</tr>
	<tr>
		<td class="category">{{ __('La mia vista') }}<br><span class="small">{{ __('Riquadri da mostrare e posizione') }}</span></td>
		<td>
@php($chosenBoxes = $user->preferences['my_view_boxes'] ?? array_keys(\App\Http\Controllers\MyViewController::BOXES))
@foreach (\App\Http\Controllers\MyViewController::BOXES as $box => $boxTitle)
			<div class="my-view-box-pref">
				<input type="hidden" name="boxes[{{ $box }}][on]" value="0">
				<label><input type="checkbox" class="ace" name="boxes[{{ $box }}][on]" value="1" @checked(in_array($box, $chosenBoxes, true))><span class="lbl padding-6">{{ __($boxTitle) }}</span></label>
				<input type="number" min="0" max="99" class="input-sm" style="width: 4.5em" name="boxes[{{ $box }}][position]" value="{{ (($i = array_search($box, $chosenBoxes, true)) !== false ? $i + 1 : 0) * 10 }}" aria-label="{{ __('Posizione di :boxTitle', ['boxTitle' => __($boxTitle)]) }}">
			</div>
@endforeach
		</td>
	</tr>
@if ($notificationsEnabled)
@foreach ($events as $event => $definition)
	<tr>
		<td class="category">
			<label for="notification-{{ $event }}">{{ __($definition['label']) }}</label>
		</td>
		<td>
			<select id="notification-{{ $event }}" name="notifications[{{ $event }}]" class="input-sm" data-ui-search="false">
				@foreach (['immediate' => __('Subito'), 'digest' => __('Riepilogo giornaliero'), 'app' => __('Solo in Tracker'), 'never' => __('Mai')] as $value => $label)<option value="{{ $value }}" @selected($user->notificationMode($event) === $value)>{{ $label }}</option>@endforeach
			</select>
		</td>
	</tr>
@endforeach
@endif
	<tr>
		<td class="category">
			<label for="timezone">
				{{ __('Fuso orario') }}			</label>
		</td>
		<td>
			<select id="timezone" name="timezone" class="input-sm">
			@foreach (collect($timezones)->groupBy(fn ($z) => explode('/', $z)[0]) as $group => $zones)
				<optgroup label="{{ $group }}">
				@foreach ($zones as $zone)<option value="{{ $zone }}" @selected($prefs['timezone'] === $zone)>{{ str_replace('_', ' ', explode('/', $zone, 2)[1] ?? $zone) }}</option>@endforeach
				</optgroup>
			@endforeach
			</select>
		</td>
	</tr>
	<tr>
		<td class="category">
			<label for="language">
				{{ __('Lingua') }}			</label>
		</td>
		<td>
			<select id="language" name="language" class="input-sm">
				@foreach ($languages as $code => $language)<option value="{{ $code }}" lang="{{ $code }}" @selected($prefs['language'] === $code)>{{ $language }}</option>@endforeach
			</select>
		</td>
	</tr>
	<tr>
		<td class="category">
			<label for="font_family">
				{{ __('Famiglia dei font') }}			</label>
		</td>
		<td>
			<select id="font_family" name="font_family" class="input-sm">
				@foreach ($fonts as $font)<option value="{{ $font }}" @selected($prefs['font_family'] === $font)>{{ $font }}</option>@endforeach
			</select>
		</td>
	</tr>
		</table>
						</div>
					</fieldset>
				</form>
			</div>
		</div>
		<div class="widget-toolbox padding-8 clearfix">
			<button form="account-prefs-update-form"
					class="btn btn-primary btn-white btn-round">
				{{ __('Aggiorna le preferenze') }}			</button>
<form method="post" action="{{ route('account.prefs.reset') }}" class="form-inline inline single-button-form">@csrf
<button type="submit" class="btn btn-primary btn-white btn-round">{{ __('Resetta le preferenze') }}</button></form>		</div>
	</div>
</div>
</div>
@endsection
