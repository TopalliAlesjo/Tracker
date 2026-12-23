{{-- print_dropzone_form_data / print_dropzone_template: caricamento file con Dropzone. --}}
@php($maxBytes = (int) config('tracker.fields.attachment_max_kb', 10240) * 1024)
		<div id="dropzone-preview-template" class="hidden">
		<div class="dz-preview dz-file-preview">
			<div class="dz-filename"><span data-dz-name></span></div>
			<img src="data:image/png;base64," alt="" data-dz-thumbnail>
			<div class="dz-error-message">
				<div class="dz-error-mark"><span><i class="fa fa-times-circle " ></i></span></div>
				<span data-dz-errormessage></span>
			</div>
			<div class="dz-size" data-dz-size></div>
			<div class="progress progress-small progress-striped active">
				<div class="progress-bar progress-bar-success" data-dz-uploadprogress></div>
			</div>
			<a class="btn btn-primary btn-white btn-round btn-xs" data-dz-remove>
				{{ __('Rimuovi file') }}			</a>
		</div>
	</div>
		<input type="hidden" name="max_file_size" value="{{ $maxBytes }}">
	<div class="dropzone center" data-force-fallback="false"
	data-max-filesize-bytes="{{ $maxBytes }}"
	data-max-filename-length="250"
	data-accepted-files=""
	data-default-message="{{ __('Allega i file trascinandoli, selezionandoli e incollandoli.') }}"
	data-fallback-message="{{ __('Il tuo browser non supporta il caricamento dei file mediante il <i>drag and drop</i>.') }}"
	data-fallback-text=""
	data-file-too-big="{{ __('Il file è troppo grande (:filesize MiB). Dimensione massima: :maxFilesize MiB.', ['filesize' => '{'.'{filesize}'.'}', 'maxFilesize' => '{'.'{maxFilesize}'.'}']) }}"
	data-invalid-file-type="{{ __('Non puoi caricare file di questo tipo.') }}"
	data-response-error="{{ __('Il server ha restituito il codice :statusCode.', ['statusCode' => '{'.'{statusCode}'.'}']) }}"
	data-cancel-upload="{{ __('Annulla caricamento') }}"
	data-cancel-upload-confirmation="{{ __('Sei sicuro di voler annullare questo caricamento?') }}"
	data-remove-file=""
	data-remove-file-confirmation=""
	data-max-files-exceeded="{{ __('Non puoi più caricare altri file.') }}"
	data-dropzone-not-supported="{{ __('Dropzone.js non supporta vecchie versioni di browser!') }}" data-dropzone_multiple_files_too_big="{{ __('I seguenti file superano la dimensione massima consentita (:maxFilesize MiB)::files', ['maxFilesize' => '{'.'{maxFilesize}'.'}', 'files' => '{'.'{files}'.'}']) }}" data-dropzone_multiple_filenames_too_long="{{ __('I seguenti nomi di file sono troppo lunghi (max :maxFilenameLength caratteri)::files', ['maxFilenameLength' => '{'.'{maxFilenameLength}'.'}', 'files' => '{'.'{files}'.'}']) }}">
		<i class="fa fa-cloud-upload upload-icon ace-icon blue fa-3x" ></i>		<br>
		<span class="bigger-150 grey">{{ __('Allega i file trascinandoli, selezionandoli e incollandoli.') }}</span>
		<div id="dropzone-previews-box" class="dropzone-previews dz-max-files-reached"></div>
	</div>
	<div class="fallback">
		<div class="dz-message" data-dz-message></div>
		<input tabindex="{{ $tabindex ?? 3 }}" id="ufile[]" name="ufile[]" type="file" size="60" multiple>
	</div>
