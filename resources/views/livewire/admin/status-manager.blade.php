<x-admin.page active="statuses" :title="__('Stati e workflow')"
    :description="__('Gli stati sono le tappe di un\'anomalia, da «appena segnalata» a «chiusa». Qui decidi quali sono, in che ordine si attraversano e chi può farle avanzare.')"
    x-data="{}" x-on:beforeunload.window="if ($wire.$get('dirty')) { $event.preventDefault(); $event.returnValue = ''; }">

    @if ($savedAt !== null)
        <div class="alert alert-success" role="status">{{ __('Stati salvati alle :time. Le modifiche valgono da subito per tutti.', ['time' => $savedAt]) }}</div>
    @endif

    @if ($conflict)
        <div class="alert alert-danger wf-conflict" role="alert">
            <div>
                <strong>{{ __('Un altro amministratore ha salvato gli stati mentre li modificavi.') }}</strong>
                <p>{{ __('Per non cancellare il suo lavoro le tue modifiche non sono state salvate. Annotale, carica la versione aggiornata e ripetile.') }}</p>
            </div>
            <button type="button" class="btn btn-white" wire:click="discard"
                    wire:confirm="{{ __('Caricare la versione aggiornata? Le tue modifiche non salvate andranno perse.') }}">{{ __('Carica la versione aggiornata') }}</button>
        </div>
    @endif

    @include('livewire.partials.status-editor')

    <div @class(['adm-savebar', 'is-dirty' => $dirty])>
        <div class="adm-savebar-text" role="status">
            @if ($errors->any())
                <strong class="wf-bad">{{ __('Non salvato: correggi gli errori indicati nella pagina.') }}</strong>
            @elseif ($dirty)
                <strong class="wf-strong">{{ __('Modifiche non salvate:') }}</strong>
                {{ implode(', ', array_slice($changes, 0, 3)) }}@if (count($changes) > 3) {{ __('e altre :count', ['count' => count($changes) - 3]) }}@endif
            @else
                {{ __('Nessuna modifica in sospeso.') }}
            @endif
        </div>
        <button type="button" class="btn btn-white" wire:click="discard" @disabled(! $dirty)
                wire:confirm="{{ __('Annullare tutte le modifiche non salvate?') }}">{{ __('Annulla modifiche') }}</button>
        <button type="button" class="btn btn-primary" wire:click="save" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">{{ __('Salva') }}</span>
            <span wire:loading wire:target="save">{{ __('Salvataggio…') }}</span>
        </button>
    </div>
</x-admin.page>
