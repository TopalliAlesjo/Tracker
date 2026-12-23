@props(['project' => null, 'id' => null, 'toolbar' => false, 'uploads' => false, 'attachmentsModel' => null, 'label' => null])
{{--
    Area di testo per note e descrizioni: suggerimenti «@utente» e, con :toolbar="true",
    barra Markdown, anteprima e immagini incollate (con :uploads="true").
    Esempio: <x-mention-textarea wire:model="body" :project="$ticket->project_id" toolbar uploads attachments-model="pendingAttachments" />
--}}
@php($id ??= 'mention-'.\Illuminate\Support\Str::random(8))
<div @class(['mention-field', 'editor' => $toolbar])
     x-data="mentionInput({ url: @js(route('mentions.users')), project: @js($project), previewUrl: @js($toolbar ? route('markdown.preview') : null), uploadUrl: @js($uploads ? route('attachments.upload') : null), attachmentsModel: @js($attachmentsModel) })"
     x-on:click.outside="close()">
    @if ($toolbar)
        <div class="editor-bar">
            <div class="editor-tabs" role="tablist">
                <button type="button" role="tab" x-bind:aria-selected="(tab === 'write').toString()" x-on:click="tab = 'write'; $nextTick(() => input.focus())">{{ __('Scrivi') }}</button>
                <button type="button" role="tab" x-bind:aria-selected="(tab === 'preview').toString()" x-on:click="showPreview()">{{ __('Anteprima') }}</button>
            </div>
            <div class="editor-tools" x-show="tab === 'write'" role="toolbar" aria-label="{{ __('Formattazione') }}" aria-controls="{{ $id }}">
                <button type="button" x-on:click="format('bold')" title="{{ __('Grassetto (Ctrl+B)') }}" aria-label="{{ __('Grassetto') }}"><strong>B</strong></button>
                <button type="button" x-on:click="format('italic')" title="{{ __('Corsivo (Ctrl+I)') }}" aria-label="{{ __('Corsivo') }}"><em>I</em></button>
                <button type="button" x-on:click="format('strike')" title="{{ __('Barrato') }}" aria-label="{{ __('Barrato') }}"><s>S</s></button>
                <span class="sep" aria-hidden="true"></span>
                <button type="button" x-on:click="format('code')" title="{{ __('Codice') }}" aria-label="{{ __('Codice in linea') }}"><code>&lt;/&gt;</code></button>
                <button type="button" x-on:click="format('codeblock')" title="{{ __('Blocco di codice') }}" aria-label="{{ __('Blocco di codice') }}">{ }</button>
                <button type="button" x-on:click="format('quote')" title="{{ __('Citazione') }}" aria-label="{{ __('Citazione') }}">❝</button>
                <span class="sep" aria-hidden="true"></span>
                <button type="button" x-on:click="format('list')" title="{{ __('Elenco puntato') }}" aria-label="{{ __('Elenco puntato') }}">•</button>
                <button type="button" x-on:click="format('numbered')" title="{{ __('Elenco numerato') }}" aria-label="{{ __('Elenco numerato') }}">1.</button>
                <button type="button" x-on:click="format('task')" title="{{ __('Elenco di attività') }}" aria-label="{{ __('Elenco di attività') }}">☐</button>
                <button type="button" x-on:click="format('link')" title="{{ __('Link (Ctrl+K)') }}" aria-label="{{ __('Link') }}">🔗</button>
            </div>
        </div>
    @endif
    <textarea id="{{ $id }}" x-ref="input" x-show="tab === 'write'"
              x-on:input="onInput()" x-on:keydown="onKeydown($event)" x-on:blur="setTimeout(() => close(), 150)"
              x-on:paste="onPaste($event)" x-on:drop="onDrop($event)" x-on:dragover.prevent
              role="combobox" aria-autocomplete="list" aria-controls="{{ $id }}-list"
              x-bind:aria-expanded="open.toString()"
              x-bind:aria-activedescendant="open ? '{{ $id }}-opt-' + active : null"
              @if ($label) aria-label="{{ $label }}" @endif
              {{ $attributes }}>{{ $slot }}</textarea>
    {{-- Dopo un errore del modulo: le immagini già incollate restano da collegare. --}}
    @if ($uploads && ! $attachmentsModel)
        @foreach (array_filter((array) old('attachments', []), 'is_numeric') as $pendingId)<input type="hidden" name="attachments[]" value="{{ (int) $pendingId }}">@endforeach
    @endif
    @if ($toolbar)
        <div class="formatted editor-preview" x-show="tab === 'preview'" x-cloak aria-live="polite">
            <p class="muted" x-show="previewLoading">{{ __('Anteprima in corso…') }}</p>
            <div x-show="!previewLoading" x-html="previewHtml || @js('<p class="muted">'.e(__('Niente da mostrare.')).'</p>')"></div>
        </div>
        <p class="editor-hint" x-show="uploading > 0 || uploadError" x-cloak>
            <span class="muted" x-show="uploading > 0" x-cloak>{{ __('Caricamento…') }}</span>
            <span class="field-error" x-show="uploadError" x-text="uploadError" x-cloak></span>
        </p>
    @endif
    <ul id="{{ $id }}-list" class="mention-list" role="listbox" aria-label="{{ __('Utenti') }}"
        x-show="open" x-cloak x-bind:style="`top: ${top}px; left: ${left}px`">
        <template x-for="(item, index) in items" x-bind:key="item.username">
            <li role="option" x-bind:id="'{{ $id }}-opt-' + index" x-bind:aria-selected="(index === active).toString()"
                x-on:mousedown.prevent="choose(item)" x-on:mouseenter="active = index">
                <strong x-text="'@' + item.username"></strong>
                <span x-text="item.name"></span>
            </li>
        </template>
    </ul>
</div>
