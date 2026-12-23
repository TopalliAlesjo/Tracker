{{-- Vista «Tabella completa»: tutti i passaggi e tutti i permessi insieme. --}}
@php($dot = fn (array $row): string => \App\Support\Color::normalize((string) $row['color']) ?? 'transparent')
<section class="adm-card">
    <header class="adm-card-head">
        <div>
            <h2>{{ __('Passaggi tra stati') }}</h2>
            <p>{{ __('Parti dalla riga (stato attuale) e spunta le colonne in cui l\'anomalia può passare.') }}</p>
        </div>
        <ul class="wf-legend">
            <li><span class="wf-cell-sample is-on"></span> {{ __('passaggio permesso') }}</li>
            <li><span class="wf-cell-sample"></span> {{ __('non permesso') }}</li>
            <li><span class="wf-cell-sample is-self"></span> {{ __('stesso stato') }}</li>
            @if (collect($rows)->contains(fn (array $row): bool => ! $row['is_active']))<li><s>{{ __('Nome') }}</s> {{ __('disattivato, ignorato') }}</li>@endif
        </ul>
    </header>
    <div class="adm-card-body is-flush">
        <div class="wf-matrix-wrap" x-data="workflowMatrix" x-on:mouseover="mark($event.target)" x-on:mouseleave="mark(null)" x-on:focusin="mark($event.target)" tabindex="0" role="region" aria-label="{{ __('Passaggi tra stati') }}">
            <table class="wf-matrix">
                <thead>
                    <tr>
                        <th scope="col" class="wf-corner">{{ __('Da ↓ a →') }}</th>
                        @foreach ($rows as $target)
                            <th scope="col" wire:key="col-{{ $target['uid'] }}" @class(['is-inactive' => ! $target['is_active']])><span class="wf-vertical"><span class="adm-dot" style="background: {{ $dot($target) }}"></span>{{ $names[$target['uid']] }}</span></th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $i => $row)
                        <tr wire:key="transition-{{ $row['uid'] }}">
                            <th scope="row" @class(['is-inactive' => ! $row['is_active']])><span class="wf-rowhead"><span class="adm-dot" style="background: {{ $dot($row) }}"></span>{{ $names[$row['uid']] }}</span></th>
                            @foreach ($rows as $target)
                                @if ($target['uid'] === $row['uid'])
                                    <td class="is-self" wire:key="cell-{{ $row['uid'] }}-{{ $target['uid'] }}"></td>
                                @else
                                    <td wire:key="cell-{{ $row['uid'] }}-{{ $target['uid'] }}"><label class="wf-cell" title="{{ $names[$row['uid']] }} → {{ $names[$target['uid']] }}"><input type="checkbox" wire:model.live="rows.{{ $i }}.next" value="{{ $target['uid'] }}"
                                        aria-label="{{ __('Da :from a :to', ['from' => $names[$row['uid']], 'to' => $names[$target['uid']]]) }}"><span aria-hidden="true"></span></label></td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>

<section class="adm-card">
    <header class="adm-card-head">
        <div>
            <h2>{{ __('Chi può impostare ogni stato') }}</h2>
            <p>{{ __('Il ruolo deve essere abilitato per lo stato di arrivo, oltre al passaggio della tabella qui sopra.') }}</p>
        </div>
    </header>
    <div class="adm-card-body is-flush">
        <div class="wf-matrix-wrap" x-data="workflowMatrix" x-on:mouseover="mark($event.target)" x-on:mouseleave="mark(null)" x-on:focusin="mark($event.target)" tabindex="0" role="region" aria-label="{{ __('Chi può impostare ogni stato') }}">
            <table class="wf-matrix is-roles">
                <thead>
                    <tr>
                        <th scope="col" class="wf-corner">{{ __('Stato') }}</th>
                        @foreach ($roles as $roleLabel)
                            <th scope="col">{{ $roleLabel }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $i => $row)
                        <tr wire:key="roles-{{ $row['uid'] }}">
                            <th scope="row" @class(['is-inactive' => ! $row['is_active']])><span class="wf-rowhead"><span class="adm-dot" style="background: {{ $dot($row) }}"></span>{{ $names[$row['uid']] }}</span></th>
                            @foreach ($roles as $role => $roleLabel)
                                <td><label class="wf-cell" title="{{ $roleLabel }}: {{ $names[$row['uid']] }}"><input type="checkbox" wire:model.live="rows.{{ $i }}.roles" value="{{ $role }}"
                                    aria-label="{{ __(':role può impostare :status', ['role' => $roleLabel, 'status' => $names[$row['uid']]]) }}"><span aria-hidden="true"></span></label></td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>
