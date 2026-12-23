{{-- Vista «Mappa»: tutto il percorso a fasce, con i collegamenti del solo stato scelto. --}}
@php
    $first = $current !== null && isset($map[$rows[$current]['uid']]) ? $rows[$current]['uid'] : (array_key_first($map) ?? '');
    $inactive = array_filter($rows, fn (array $row): bool => ! $row['is_active']);
@endphp
@if ($map === [])
    <section class="adm-card"><x-admin.empty icon="fa-sitemap" :title="__('Nessuno stato attivo')">{{ __('Aggiungi o attiva uno stato per vedere il percorso.') }}</x-admin.empty></section>
@else
<div class="wf-map" x-data="workflowMap(@js($map), @js($first))">
    <section class="adm-card">
        <header class="adm-card-head">
            <div>
                <h2>{{ __('Il percorso di un\'anomalia') }}</h2>
                <p>{{ __('Scegli uno stato: si accendono quelli da cui si arriva e quelli in cui si può andare.') }}</p>
            </div>
            <ul class="wf-legend">
                <li><span class="wf-tag is-prev">←</span> {{ __('da qui si arriva') }}</li>
                <li><span class="wf-tag is-next">→</span> {{ __('qui si può andare') }}</li>
            </ul>
        </header>
        <div class="adm-card-body wf-bands">
            @foreach ($types as $type)
                @php($band = array_filter($map, fn (array $node): bool => $node['type'] === $type['value']))
                <div class="wf-band is-{{ $type['value'] }}">
                    <h3>{{ $type['band'] }} <span class="adm-count">{{ count($band) }}</span></h3>
                    <div class="wf-nodes">
                        @forelse ($band as $uid => $node)
                            <button type="button" class="wf-node" wire:key="node-{{ $uid }}" style="--wf-color: {{ $node['color'] }}"
                                    x-on:click="choose(@js($uid))" x-bind:class="nodeClass(@js($uid))" x-bind:aria-pressed="current === @js($uid)">
                                <span class="wf-node-name">{{ $node['name'] }}</span>
                                <span class="wf-node-info">@if ($node['initial'])<span class="wf-start">{{ __('Inizio') }}</span>@endif<span x-text="relationLabel(@js($uid))"></span></span>
                            </button>
                        @empty
                            <p class="adm-hint">{{ __('Nessuno stato.') }}</p>
                        @endforelse
                    </div>
                </div>
                @if (! $loop->last)<i class="fa fa-long-arrow-right wf-band-arrow" aria-hidden="true"></i>@endif
            @endforeach
        </div>
        @if ($inactive !== [])
            <footer class="adm-card-foot wf-inactive">
                <span class="adm-hint">{{ __('Disattivati, fuori dal percorso:') }}</span>
                @foreach ($inactive as $row)
                    <button type="button" class="wf-link" wire:click="openStatus('{{ $row['uid'] }}')">{{ $names[$row['uid']] }}</button>
                @endforeach
            </footer>
        @endif
    </section>

    <section class="adm-card">
        <header class="adm-card-head">
            <div>
                <h2><span class="adm-dot" x-bind:style="'background:' + node.color"></span> <span x-text="node.name">{{ $map[$first]['name'] }}</span></h2>
                <p aria-live="polite" x-text="node.summary">{{ $map[$first]['summary'] }}</p>
            </div>
            <div class="adm-actions"><button type="button" class="btn btn-white" x-on:click="$wire.openStatus(current)"><i class="fa fa-pencil" aria-hidden="true"></i> {{ __('Modifica questo stato') }}</button></div>
        </header>
        <div class="adm-card-body wf-focus" x-ref="focus">
            <svg class="wf-arrows" aria-hidden="true"><path class="is-prev" x-bind:d="paths.prev"></path><path class="is-next" x-bind:d="paths.next"></path></svg>
            <div class="wf-side">
                <h3>{{ __('Ci si arriva da') }}</h3>
                <template x-for="uid in node.prev" x-bind:key="uid">
                    <button type="button" class="wf-node" data-side="prev" x-on:click="choose(uid)" x-bind:style="'--wf-color:' + nodes[uid].color"><span class="wf-node-name" x-text="nodes[uid].name"></span></button>
                </template>
                <p class="wf-none" x-show="node.prev.length === 0" x-text="node.initial ? @js(__('Le nuove anomalie partono da qui.')) : @js(__('Nessuno stato porta qui.'))"></p>
            </div>
            <div class="wf-center"><div class="wf-node is-self" x-ref="center" x-bind:style="'--wf-color:' + node.color"><span class="wf-node-name" x-text="node.name">{{ $map[$first]['name'] }}</span></div></div>
            <div class="wf-side">
                <h3>{{ __('Si può passare a') }}</h3>
                <template x-for="uid in node.next" x-bind:key="uid">
                    <button type="button" class="wf-node" data-side="next" x-on:click="choose(uid)" x-bind:style="'--wf-color:' + nodes[uid].color"><span class="wf-node-name" x-text="nodes[uid].name"></span></button>
                </template>
                <p class="wf-none" x-show="node.next.length === 0">{{ __('Da qui non si va da nessuna parte.') }}</p>
            </div>
        </div>
    </section>
</div>
@endif
