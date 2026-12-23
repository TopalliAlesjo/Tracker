{{-- Vista «Stati»: elenco a sinistra, lo stato scelto a destra. --}}
<div @class(['adm-split', 'wf-split', 'has-selection' => $selected !== ''])>
    <section class="adm-card wf-list">
        <header class="adm-card-head">
            <div>
                <h2>{{ __('Stati') }} <span class="adm-count">{{ count($rows) }}</span></h2>
                <p>{{ __('L\'ordine vale anche in elenchi e filtri.') }}</p>
            </div>
        </header>
        @if ($rows === [])
            <x-admin.empty icon="fa-random" :title="__('Nessuno stato')">{{ __('Serve almeno uno stato iniziale e uno di tipo Chiuso.') }}</x-admin.empty>
        @else
            <ul class="wf-rows">
                @foreach ($rows as $i => $row)
                    <li wire:key="status-{{ $row['uid'] }}" @class(['wf-row', 'is-current' => $i === $current, 'is-inactive' => ! $row['is_active'], 'has-error' => isset($rowErrors[$row['uid']])])>
                        <button type="button" class="wf-row-main" wire:click="openStatus('{{ $row['uid'] }}')" @if ($i === $current) aria-current="true" @endif>
                            <span class="adm-dot" style="background: {{ \App\Support\Color::normalize((string) $row['color']) ?? 'transparent' }}"></span>
                            <span class="wf-row-text">
                                <span class="wf-row-name">{{ $names[$row['uid']] }}@if (in_array($row['uid'], $changedUids, true))<span class="wf-changed" title="{{ __('Modificato, non ancora salvato') }}"><span class="sr-only">{{ __('modificato') }}</span></span>@endif</span>
                                @if ($row['is_initial'] || $row['type'] !== 'open' || ! $row['is_active'] || isset($rowErrors[$row['uid']]) || in_array($row['uid'], array_column($issues, 'uid'), true))
                                    <span class="wf-badges">
                                        @if (isset($rowErrors[$row['uid']]))<span class="adm-badge is-bad">{{ __('Da correggere') }}</span>@endif
                                        @if ($row['is_initial'])<span class="adm-badge is-info">{{ __('Iniziale') }}</span>@endif
                                        @if ($row['type'] === 'resolved')<span class="adm-badge is-ok">{{ __('Risolto') }}</span>@endif
                                        @if ($row['type'] === 'closed')<span class="adm-badge">{{ __('Chiuso') }}</span>@endif
                                        @if (! $row['is_active'])<span class="adm-badge">{{ __('Disattivato') }}</span>@endif
                                        @if (in_array($row['uid'], array_column($issues, 'uid'), true))<span class="adm-badge is-warn">{{ __('Da verificare') }}</span>@endif
                                    </span>
                                @endif
                            </span>
                        </button>
                        <span class="wf-row-move">
                            <button type="button" wire:click="moveStatus({{ $i }}, -1)" @disabled($loop->first) title="{{ __('Sposta su') }}" aria-label="{{ __('Sposta su :status', ['status' => $names[$row['uid']]]) }}"><i class="fa fa-chevron-up" aria-hidden="true"></i></button>
                            <button type="button" wire:click="moveStatus({{ $i }}, 1)" @disabled($loop->last) title="{{ __('Sposta giù') }}" aria-label="{{ __('Sposta giù :status', ['status' => $names[$row['uid']]]) }}"><i class="fa fa-chevron-down" aria-hidden="true"></i></button>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
        <footer class="adm-card-foot">
            <button type="button" class="btn btn-white" wire:click="addStatus"><i class="fa fa-plus" aria-hidden="true"></i> {{ __('Aggiungi stato') }}</button>
        </footer>
    </section>

    @if ($current !== null)
        @include('livewire.partials.status-editor-detail', ['i' => $current, 'row' => $rows[$current]])
    @endif
</div>
