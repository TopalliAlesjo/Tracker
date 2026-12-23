{{-- bugnote_add_inc.php, con bozze della nota (data-note-draft) come la versione personale. --}}
@if ($flags['note'])
<div class="col-md-12 col-xs-12 noprint">
<a id="addbugnote"></a>
<div class="space-10"></div>
<form id="bugnoteadd"
	method="post"
	action="{{ route('notes.store', $ticket) }}"
	enctype="multipart/form-data"
	data-note-draft="1"
	data-draft-mode="add"
	data-draft-user-id="{{ auth()->id() }}"
	data-draft-bug-id="{{ $ticket->id }}"
	data-draft-restore="0"
	data-draft-clear="{{ session('note_draft_clear') ? 1 : 0 }}"
	data-draft-field-selector="textarea[name='bugnote_text']"
	data-draft-private-selector="input[name='private']"
	data-draft-time-selector="input[name='time_tracking']"
	>
	@csrf
	@php($collapsedAdd = str_contains((string) ($_COOKIE['TRACKER_COLLAPSE_SETTINGS'] ?? ''), 'bugnote_add:1'))
	<div id="bugnote_add" class="widget-box widget-color-blue2 {{ $collapsedAdd ? 'collapsed' : '' }}">
		<div class="widget-header widget-header-small">
			<h4 class="widget-title lighter">
				<i class="fa fa-comment ace-icon" ></i>				{{ __('Inserisci nota') }}			</h4>
			<div class="widget-toolbar">
				<a data-action="collapse" href="#">
					<i class="fa {{ $collapsedAdd ? 'fa-chevron-down' : 'fa-chevron-up' }} 1 ace-icon bigger-125" ></i>				</a>
			</div>
		</div>
		<div class="widget-body">
		<div class="widget-main no-padding">
		<div class="table-responsive">
		<table class="table table-bordered table-condensed">
		<tbody>
@if ($flags['note_private'])
			<tr>
				<th class="category">
					{{ __('Visibilità') }}				</th>
				<td>
				<label for="bugnote_add_view_status">
					<input type="checkbox" class="ace" id="bugnote_add_view_status" name="private" value="1" @checked(old('private', $notePrivateDefault ?? false)) />
					<span class="lbl padding-6"><x-private-icon /> {{ __('privato') }}</span>
				</label>
				</td>
			</tr>
@endif
@if (($noteTemplates ?? collect())->isNotEmpty())
			<tr>
				<th class="category"><label for="note-template">{{ __('Testo predefinito') }}</label></th>
				<td><select id="note-template" class="input-sm" data-note-template="bugnote_text" data-ui-search="false"><option value="">{{ __('(inserisci…)') }}</option>@foreach ($noteTemplates as $template)<option value="{{ $template->body }}">{{ $template->name }}</option>@endforeach</select></td>
			</tr>
@endif
			<tr>
				<th class="category width-15">
					{{ __('Nota') }}				</th>
				<td class="width-85">
					<x-mention-textarea name="bugnote_text" id="bugnote_text" class="form-control" rows="7" maxlength="65535" :project="$ticket->project_id" data-shortcut="note" :label="__('Nota')" toolbar :uploads="$flags['upload']">{{ old('bugnote_text') }}</x-mention-textarea>
				</td>
			</tr>
@if ($flags['time'])
			<tr>
				<th class="category"><label for="time_tracking">{{ __('Tempo impiegato (H:MM)') }}</label></th>
				<td><input type="text" id="time_tracking" name="time_tracking" class="input-sm" size="6" maxlength="10" placeholder="0:00" value="{{ old('time_tracking') }}" />
					@error('time_tracking')<span class="field-error">{{ $message }}</span>@enderror</td>
			</tr>
@endif
@if ($flags['upload'])
			<tr id="bugnote-attach-files">
				<th class="category">
					{{ __('Carica file') }}					<br />
					@php($maxBytes = (int) config('tracker.fields.attachment_max_kb', 10240) * 1024)
					<span class="small" title="{{ __('Dimensione massima: :maxBytes byte', ['maxBytes' => \App\Support\Locales::number($maxBytes)]) }}">{{ __('Dimensione massima: :maxBytes KiB', ['maxBytes' => \App\Support\Locales::number($maxBytes / 1024)]) }}</span>				</th>
				<td>
					@include('tickets.partials.dropzone')
				</td>
			</tr>
@endif
		</tbody>
</table>
</div>
</div>
	<div class="widget-toolbox padding-8 clearfix">
		<input type="submit" class="btn btn-primary btn-round btn-solid" value="{{ __('Inserisci nota') }}" />
	</div>
</div>
</div>
</form>
</div>
@endif
