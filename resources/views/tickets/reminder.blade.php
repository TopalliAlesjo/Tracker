{{-- bug_reminder_page.php: modulo del promemoria e, sotto, la pagina dell'anomalia. --}}
@extends('layouts.app')

@section('content')
<div id="send-reminder-div" class="col-md-12 col-xs-12">
<form method="post" action="{{ route('tickets.reminder.send', $ticket) }}">
@csrf
<div class="widget-box widget-color-blue2">
<div class="widget-header widget-header-small">
	<h4 class="widget-title lighter">
		<i class="fa fa-envelope ace-icon" ></i>		{{ __('Invia un promemoria') }}	</h4>
</div>
<div class="widget-body">
	<div class="widget-main no-padding">
		<div class="table-responsive">
<table class="table table-bordered table-condensed table-striped reminder-form">
	<tr>
		<th class="category width-20"><span class="required">*</span> {{ __('Destinatari') }}</th>
		<td>
@php($chosen = array_map('strval', array_filter((array) old('to', []), 'is_scalar')))
			<div class="reminder-people" role="group" aria-label="{{ __('Destinatari') }}">
@forelse ($recipients as $recipient)
				<label><input type="checkbox" class="ace" name="to[]" value="{{ $recipient->id }}" @checked(in_array((string) $recipient->id, $chosen, true)) /><span class="lbl padding-6">{{ \App\Support\Ui\TicketUi::userOption($recipient) }}</span></label>
@empty
				<span class="muted">{{ __('Nessun utente può ricevere un promemoria su questa anomalia.') }}</span>
@endforelse
			</div>
		</td>
	</tr>
	<tr>
		<th class="category"><span class="required">*</span> <label for="reminder-text">{{ __('Messaggio') }}</label></th>
		<td>
			<textarea id="reminder-text" name="bugnote_text" class="form-control" rows="7" maxlength="65535" required>{{ old('bugnote_text') }}</textarea>
		</td>
	</tr>
@if ($canPrivate)
	<tr>
		<th class="category">{{ __('Visibilità') }}</th>
		<td>
			<input type="checkbox" id="bugnote_add_view_status" class="ace" name="private" value="1" @checked(old('private')) />
			<label class="lbl padding-6" for="bugnote_add_view_status">{{ __('privato') }}</label>
		</td>
	</tr>
@endif
</table>
	</div>
		</div>
		<div class="widget-toolbox padding-8 clearfix">
			<input type="submit" class="btn btn-primary btn-white btn-round" value="{{ __('Invia promemoria') }}" />
		</div>
	</div>
	</div>
	</form>
	<br>
	<div class="alert alert-info">
		<p>
		<i class="fa fa-info-circle fa-lg" ></i> {{ __('Il promemoria arriva agli utenti scelti e resta tra le note dell\'anomalia. Da quel momento la tengono sotto controllo: possono smettere con «Non tenere sotto controllo».') }}
		</p>
	</div>
</div>
@include('tickets.partials.details', ['hideButtons' => true])
@include('tickets.partials.activities')
@endsection
