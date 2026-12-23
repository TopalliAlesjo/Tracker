{{-- print_bug_attachment(): nome, dimensione, cestino e anteprima delle immagini. --}}
@php
    $ext = strtolower(pathinfo($file->filename, PATHINFO_EXTENSION));
    $icons = ['7z' => 'fa-file-archive-o', 'zip' => 'fa-file-archive-o', 'rar' => 'fa-file-archive-o', 'gz' => 'fa-file-archive-o', 'tar' => 'fa-file-archive-o', 'tgz' => 'fa-file-archive-o',
        'c' => 'fa-file-code-o', 'cpp' => 'fa-file-code-o', 'css' => 'fa-file-code-o', 'htm' => 'fa-file-code-o', 'html' => 'fa-file-code-o',
        'csv' => 'fa-file-text-o', 'diff' => 'fa-file-text-o', 'log' => 'fa-file-text-o', 'md' => 'fa-file-text-o', 'patch' => 'fa-file-text-o', 'txt' => 'fa-file-text-o', '' => 'fa-file-text-o',
        'doc' => 'fa-file-word-o', 'docx' => 'fa-file-word-o', 'rtf' => 'fa-file-word-o', 'eml' => 'fa-envelope-o', 'msg' => 'fa-envelope-o',
        'gif' => 'fa-file-image-o', 'jpg' => 'fa-file-image-o', 'jpeg' => 'fa-file-image-o', 'png' => 'fa-file-image-o', 'webp' => 'fa-file-image-o',
        'mp3' => 'fa-file-audio-o', 'mp4' => 'fa-file-movie-o', 'mov' => 'fa-file-movie-o', 'pdf' => 'fa-file-pdf-o',
        'ppt' => 'fa-file-powerpoint-o', 'pptx' => 'fa-file-powerpoint-o', 'xls' => 'fa-file-excel-o', 'xlsx' => 'fa-file-excel-o'];
    $icon = $icons[$ext] ?? 'fa-file-o';
    $canDelete = empty($readonly) && (\App\Support\Projects\ProjectPermissions::can(auth()->user(), $ticket->project, 'attachments.delete')
        || ($file->user_id === auth()->id() && \App\Support\Projects\ProjectPermissions::can(auth()->user(), $ticket->project, 'attachments.upload')));
    $download = route('attachments.download', $file);
    $collapseId = 'attachment_preview_'.$file->id;
    $previewKind = $file->previewKind();
    $previewButton = $previewKind === null ? '' : '<button type="button" class="attachment-preview-btn noprint" data-attachment-preview="'.$previewKind.'"'
        .' data-url="'.e($previewKind === 'code' ? route('attachments.source', $file) : route('attachments.preview', $file)).'"'
        .' data-download="'.e($download).'" data-title="'.e($file->filename).'"'
        .' title="'.($previewKind === 'code' ? __('Leggi il codice') : __('Apri anteprima')).': '.e($file->filename).'" aria-label="'.e(__($previewKind === 'code' ? 'Leggi il codice di :name' : 'Apri anteprima di :name', ['name' => $file->filename])).'">'
        .'<i class="fa '.($previewKind === 'code' ? 'fa-code' : 'fa-eye').'" aria-hidden="true"></i></button>';
@endphp
<div class="well well-xs">
@if ($file->isImage())
<div id="{{ $collapseId }}_open" class=" collapse-open noprint">
@endif
<a href="{{ $download }}"><i class="fa {{ $icon }} " title="{{ __('Icona del file :ext', ['ext' => $ext]) }}"></i></a> <a href="{{ $download }}">{{ $file->filename }}</a> {{ __('(:size byte)', ['size' => \App\Support\Locales::number($file->size)]) }} {!! $previewButton !!}@if ($canDelete)<form method="post" action="{{ route('attachments.destroy', $file) }}" class="inline pull-right" data-confirm="{{ __('Vuoi davvero eliminare questo allegato?') }}">@csrf @method('DELETE')<button type="submit" class="btn-link noprint red zoom-130"><i class="fa fa-trash-o 1 ace-icon bigger-115" ></i></button></form>@endif
@if ($file->isImage())
 &nbsp;&nbsp;<a id="{{ $collapseId }}_open_link" class="collapse-link noprint"><i class="fa fa-chevron-up bigger-120" title="-"></i></a>
<div class="bug-attachment-preview-image"><a href="{{ $download }}"><img src="{{ route('attachments.show', $file) }}" alt="{{ $file->filename }}" loading="lazy" style="border: 0; max-height:250px;" /></a></div></div>
<div id="{{ $collapseId }}_closed" class="collapse-section-closed  collapse-closed"><a href="{{ $download }}"><i class="fa {{ $icon }} " title="{{ __('Icona del file :ext', ['ext' => $ext]) }}"></i></a> <a href="{{ $download }}">{{ $file->filename }}</a> {{ __('(:size byte)', ['size' => \App\Support\Locales::number($file->size)]) }} {!! $previewButton !!} &nbsp;&nbsp;<a id="{{ $collapseId }}_closed_link" class="collapse-link noprint"><i class="fa fa-chevron-down bigger-120" title="+"></i></a></div>
@else
<br />
@endif
</div>
