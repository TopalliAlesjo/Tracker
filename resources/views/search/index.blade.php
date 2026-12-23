{{-- Ricerca globale. --}}
@extends('layouts.app')
@php($hl = fn (string $text, int $context = 0) => \App\Http\Controllers\SearchController::highlight($text, $q, $context))

@section('content')
<div class="col-md-12 col-xs-12">
<div class="space-10"></div>
<form method="get" action="{{ route('search') }}" class="form-inline padding-8">
	<label for="search-q" class="sr-only">{{ __('Cerca') }}</label>
	<input id="search-q" type="search" name="q" value="{{ $q }}" class="input-sm" size="50" maxlength="100" placeholder="{{ __('Cerca in anomalie, note e allegati') }}" autofocus>
	<input type="submit" class="btn btn-primary btn-sm btn-white btn-round" value="{{ __('Cerca') }}">
</form>
@if (mb_strlen($q) < 2)
	<p class="lead">{{ __('Scrivi almeno due caratteri.') }}</p>
@else
@foreach ([[__('Anomalie'), $tickets, 'fa-bug'], [__('Note'), $notes, 'fa-comments'], [__('Allegati'), $files, 'fa-paperclip']] as [$heading, $items, $icon])
<div class="widget-box widget-color-blue2">
	<div class="widget-header widget-header-small"><h4 class="widget-title lighter"><i class="fa {{ $icon }} ace-icon"></i> {{ $heading }} <span class="badge">{{ $items->count() }}</span></h4></div>
	<div class="widget-body"><div class="widget-main no-padding"><div class="table-responsive">
	<table class="table table-striped table-bordered table-condensed search-results">
@forelse ($items as $item)
@if ($heading === __('Anomalie'))
		<tr><td class="nowrap"><a href="{{ route('tickets.show', $item) }}">{{ $item->displayId() }}</a></td><td>{{ $hl($item->summary) }}</td><td class="nowrap">{{ $item->project->name }}</td><td class="nowrap">{{ $item->status->label() }}</td></tr>
@elseif ($heading === __('Note'))
		<tr><td class="nowrap"><a href="{{ route('tickets.show', $item->ticket).'#c'.$item->id }}">{{ $item->ticket->displayId() }}</a></td><td>{{ $hl($item->body, 80) }}</td><td class="nowrap">{{ $item->user->username ?? '' }}</td><td class="nowrap">{{ \App\Support\Ui\TicketUi::dateTime($item->created_at) }}</td></tr>
@else
		<tr><td class="nowrap"><a href="{{ route('tickets.show', (int) $item->ticket_id) }}">{{ \App\Models\Ticket::formatId((int) $item->ticket_id) }}</a></td><td><a href="{{ route('attachments.download', $item) }}">{{ $hl($item->filename) }}</a></td><td class="nowrap">{{ __(':size byte', ['size' => \App\Support\Locales::number($item->size)]) }}</td><td class="nowrap">{{ \App\Support\Ui\TicketUi::dateTime($item->created_at) }}</td></tr>
@endif
@empty
		<tr><td>{{ __('Nessun risultato.') }}</td></tr>
@endforelse
	</table>
	</div></div></div>
</div>
<div class="space-10"></div>
@endforeach
@endif
</div>
@endsection
