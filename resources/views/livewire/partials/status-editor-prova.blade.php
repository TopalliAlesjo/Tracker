{{-- Vista «Prova»: che cosa può fare un ruolo da uno stato, anche con le modifiche non salvate. --}}
@php
    $allowed = array_filter($preview, fn (array $result): bool => $result['allowed']);
    $denied = array_filter($preview, fn (array $result): bool => ! $result['allowed']);
    $colors = array_map(fn (array $row): string => \App\Support\Color::normalize((string) $row['color']) ?? 'transparent', array_column($rows, null, 'uid'));
    $roleName = $roles[$simRole] ?? '';
    $fromName = $names[$simFrom] ?? '';
@endphp
<section class="adm-card">
    <header class="adm-card-head">
        <div>
            <h2>{{ __('Prova il percorso') }}</h2>
            <p>{{ __('Controlla che cosa vedrà ogni persona. Vale anche per le modifiche non ancora salvate.') }}</p>
        </div>
    </header>
    <div class="adm-card-body wf-sim">
        <x-admin.field :label="__('Sono un')" for="wf-sim-role">
            <select id="wf-sim-role" data-ui-search="false" wire:model.live="simRole">
                @foreach ($roles as $role => $roleLabel)
                    <option value="{{ $role }}">{{ $roleLabel }}</option>
                @endforeach
            </select>
        </x-admin.field>
        <x-admin.field :label="__('e l\'anomalia è in')" for="wf-sim-from">
            <select id="wf-sim-from" data-ui-search="false" wire:model.live="simFrom">
                @foreach ($names as $uid => $name)
                    <option value="{{ $uid }}">{{ $name }}</option>
                @endforeach
            </select>
        </x-admin.field>
    </div>
</section>

<section class="adm-card" aria-live="polite">
    <header class="adm-card-head">
        <div>
            <h2><i class="fa fa-check-circle" aria-hidden="true"></i> {{ __('Posso passarla a') }} <span class="adm-count">{{ count($allowed) }}</span></h2>
            @foreach ($previewNotes as $note)
                <p>{{ $note }}</p>
            @endforeach
        </div>
    </header>
    <div class="adm-card-body">
        @if ($allowed === [])
            <p>{{ __('A nessuno stato: per chi è «:role» un\'anomalia in «:status» resta ferma finché non interviene un altro ruolo.', ['role' => $roleName, 'status' => $fromName]) }}</p>
        @else
            <div class="adm-chips">
                @foreach ($allowed as $uid => $result)
                    <span class="adm-chip" wire:key="allowed-{{ $uid }}"><span class="adm-dot" style="background: {{ $colors[$uid] }}"></span> {{ $names[$uid] }}</span>
                @endforeach
            </div>
        @endif
    </div>
</section>

@if ($denied !== [])
    <section class="adm-card">
        <header class="adm-card-head">
            <div>
                <h2><i class="fa fa-ban wf-muted" aria-hidden="true"></i> {{ __('Non posso passarla a') }} <span class="adm-count">{{ count($denied) }}</span></h2>
                <p>{{ __('Per ogni stato, che cosa manca e dove cambiarlo.') }}</p>
            </div>
        </header>
        <ul class="wf-denied">
            @foreach ($denied as $uid => $result)
                <li wire:key="denied-{{ $uid }}">
                    <span class="wf-denied-name"><span class="adm-dot" style="background: {{ $colors[$uid] }}"></span> {{ $names[$uid] }}</span>
                    <span class="wf-denied-why">
                        @if (! $result['transition'])<span>{{ __('Da «:from» non è previsto il passaggio.', ['from' => $fromName]) }}</span>@endif
                        @if (! $result['role'])<span>{{ __('Il ruolo «:role» non è abilitato per questo stato.', ['role' => $roleName]) }}</span>@endif
                        @if ($result['limit'] === 'reopen')<span>{{ __('Il ruolo «:role» non può riaprire le anomalie.', ['role' => $roleName]) }}</span>@endif
                        @if ($result['limit'] === 'readonly')<span>{{ __('In «:from» l\'anomalia è in sola lettura per il ruolo «:role»: prima va riaperta.', ['from' => $fromName, 'role' => $roleName]) }}</span>@endif
                    </span>
                    <button type="button" class="wf-link" wire:click="openStatus('{{ $uid }}')">{{ __('Modifica') }}<span class="sr-only"> {{ $names[$uid] }}</span></button>
                </li>
            @endforeach
        </ul>
    </section>
@endif
