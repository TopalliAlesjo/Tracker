{{-- bugnote_edit_page.php --}}
@extends('layouts.app')

@section('content')
<div class="col-md-12 col-xs-12">
<form method="post" action="{{ route('notes.update', $note) }}"
	data-note-draft="1"
	data-draft-mode="edit"
	data-draft-user-id="{{ auth()->id() }}"
	data-draft-bug-id="{{ $note->ticket_id }}"
	data-draft-note-id="{{ $note->id }}"
	data-draft-restore="{{ request()->has('note_draft_restore') ? 1 : 0 }}"
	data-draft-clear="{{ request()->has('note_draft_clear') ? 1 : 0 }}"
	data-draft-field-selector="textarea[name='bugnote_text']"
	data-draft-time-selector="input[name='time_tracking']">
@csrf
@method('PUT')
<div class="widget-box widget-color-blue2">
<div class="widget-header widget-header-small">
	<h4 class="widget-title lighter">
			<i class="fa fa-comment ace-icon" ></i>		{{ __('Aggiorna la nota') }}	</h4>
	</div>
	<div class="widget-body">
		<div class="widget-main no-padding">
<div class="table-responsive">
<table class="table table-bordered table-condensed table-striped">
<tr>
	<td colspan="2">
		<x-mention-textarea id="bugnote_text" name="bugnote_text" class="form-control {{ $note->is_private ? 'bugnote-private' : '' }}" cols="80" rows="10" maxlength="65535" :project="$note->ticket->project_id" :label="__('Nota')" toolbar>{{ old('bugnote_text', $note->body) }}</x-mention-textarea>
	</td>
</tr>
</table>
	</div>
	</div>
		<div class="widget-toolbox padding-8 clearfix">
			<input type="submit" class="btn btn-primary btn-round btn-solid" value="{{ __('Aggiorna informazione') }}" />
			<a class="btn btn-primary btn-white btn-round" href="{{ route('tickets.show', $note->ticket_id) }}#c{{ $note->id }}">{{ __('Indietro') }}</a>
		</div>
	</div>
</div>
</form>
</div>
@endsection
