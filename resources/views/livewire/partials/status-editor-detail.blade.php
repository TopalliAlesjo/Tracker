{{-- Lo stato scelto: $i = posizione, $row = riga. --}}
@php
    $uid = $row['uid'];
    $name = $names[$uid];
    $color = \App\Support\Color::normalize((string) $row['color']);
    $others = array_filter($rows, fn (array $other): bool => $other['uid'] !== $uid);
    $rowIssues = array_filter($issues, fn (array $issue): bool => $issue['uid'] === $uid);
    $isOpen = $row['type'] === 'open';
@endphp
<section class="adm-card wf-detail" id="wf-detail" wire:key="detail-{{ $uid }}" aria-labelledby="wf-detail-title">
    <header class="adm-card-head">
        <div>
            <button type="button" class="wf-link wf-back" wire:click="closeStatus"><i class="fa fa-arrow-left" aria-hidden="true"></i> {{ __('Torna a tutti gli stati') }}</button>
            <h2 id="wf-detail-title"><span class="adm-dot" style="background: {{ $color ?? 'transparent' }}"></span> {{ $name }}</h2>
            @if ($row['id'] !== null)
                <p>
                    @if ($tickets === 0)
                        {{ __('Nessuna anomalia in questo stato.') }}
                    @else
                        <a href="{{ route('tickets.index', ['temporary' => 'y', 'project_id' => [0], 'status' => [$row['id']]]) }}">{{ $tickets === 1 ? __('1 anomalia') : __(':count anomalie', ['count' => $tickets]) }}</a> {{ __('in questo stato.') }}
                    @endif
                </p>
            @elseif (str_starts_with($uid, 'new:'))
                <p>{{ __('Stato nuovo: esisterà dopo il salvataggio.') }}</p>
            @endif
        </div>
    </header>

    <div class="wf-sections">
        @if ($rowIssues !== [])
            <div class="wf-section">
                @foreach ($rowIssues as $issue)
                    <p class="wf-callout is-warn"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> <span><strong>{{ $issue['message'] }}</strong> {{ $issue['help'] }}</span></p>
                @endforeach
            </div>
        @endif

        <div class="wf-section">
            <h3>{{ __('Nome e colore') }}</h3>
            <div class="wf-identity">
                <x-admin.field :label="__('Nome')" for="wf-name" required :error="'rows.'.$i.'.labels.'.$primaryLocale">
                    <input id="wf-name" type="text" maxlength="60" wire:model.live.debounce.300ms="rows.{{ $i }}.labels.{{ $primaryLocale }}" autocomplete="off"
                           @error("rows.$i.labels.$primaryLocale") aria-invalid="true" @enderror>
                </x-admin.field>
                <x-admin.field :label="__('Colore')" for="wf-color" :error="'rows.'.$i.'.color'">
                    <div class="wf-color">
                        <input id="wf-color" type="color" value="{{ $color ?? '#cccccc' }}" wire:model.live.debounce.250ms="rows.{{ $i }}.color">
                        <input type="text" maxlength="7" wire:model.live.blur="rows.{{ $i }}.color" aria-label="{{ __('Codice del colore') }}" spellcheck="false"
                               @error("rows.$i.color") aria-invalid="true" @enderror>
                    </div>
                </x-admin.field>
                <div class="adm-field">
                    <span class="adm-field-label">{{ __('Come si vedrà') }}</span>
                    <span class="wf-preview"><i class="fa fa-square fa-status-box" style="color: {{ $color ?? 'transparent' }}" aria-hidden="true"></i> {{ $name }}</span>
                </div>
            </div>
        </div>

        <div class="wf-section">
            <h3 id="wf-type">{{ __('Che cosa significa') }}</h3>
            <div class="adm-choices" role="radiogroup" aria-labelledby="wf-type">
                @foreach ($types as $type)
                    <label class="adm-choice" wire:key="type-{{ $uid }}-{{ $type['value'] }}">
                        <input type="radio" name="wf-type" value="{{ $type['value'] }}" wire:model.live="rows.{{ $i }}.type"
                               @disabled($row['is_initial'] && $type['value'] !== 'open' && $isOpen)>
                        <span><strong>{{ $type['label'] }}</strong><small>{{ $type['text'] }}</small></span>
                    </label>
                @endforeach
            </div>
            @if ($row['is_initial'] && $isOpen)
                <p class="adm-hint">{{ __('Le nuove anomalie partono da qui, quindi lo stato resta di tipo Aperto.') }}</p>
            @endif
            @error("rows.$i.type") <span class="field-error" role="alert">{{ $message }}</span> @enderror
            @foreach ($automaticUses as $use)
                <p class="wf-callout"><i class="fa fa-magic" aria-hidden="true"></i> <span>{{ $use }}</span></p>
            @endforeach
        </div>

        <div class="wf-section wf-switches">
            <div>
                <x-admin.switch :label="__('È lo stato delle nuove anomalie')" wire:key="initial-{{ $uid }}-{{ $row['is_initial'] ? 1 : 0 }}"
                    :checked="(bool) $row['is_initial']" wire:click="setInitial({{ $i }})" :disabled="$row['is_initial'] || ! $isOpen || ! $row['is_active']"
                    :hint="match (true) {
                        (bool) $row['is_initial'] => __('Per cambiarlo, apri un altro stato e attiva lì questo interruttore.'),
                        ! $isOpen => __('Possibile solo per uno stato di tipo Aperto.'),
                        ! $row['is_active'] => __('Possibile solo per uno stato attivo.'),
                        default => __('Ce n\'è uno solo: attivandolo qui si spegne in quello attuale.'),
                    }" />
                @error("rows.$i.is_initial") <span class="field-error" role="alert">{{ $message }}</span> @enderror
            </div>
            <div>
                <x-admin.switch :label="__('Attivo')" id="wf-active" :checked="(bool) $row['is_active']" wire:model.live="rows.{{ $i }}.is_active" :disabled="$row['is_initial'] && $row['is_active']"
                    :hint="match (true) {
                        $row['is_initial'] && $row['is_active'] => __('Lo stato delle nuove anomalie è sempre attivo.'),
                        $tickets > 0 => __('Se lo disattivi nessuno potrà più sceglierlo. Le anomalie che ci sono già restano qui e si possono spostare, ma non compaiono nell\'elenco normale.'),
                        default => __('Se lo disattivi nessuno potrà più sceglierlo; resta nella cronologia.'),
                    }" />
                @error("rows.$i.is_active") <span class="field-error" role="alert">{{ $message }}</span> @enderror
            </div>
        </div>

        @foreach ([
            'next' => [__('Da qui si può passare a'), __('Le destinazioni proposte quando un\'anomalia è in «:status».', ['status' => $name])],
            'previous' => [__('Ci si arriva da'), __('Gli stati da cui si può scegliere «:status». Modifica le destinazioni di quegli stati.', ['status' => $name])],
        ] as $group => [$title, $hint])
            <div class="wf-section">
                <div class="wf-section-head">
                    <h3 id="wf-{{ $group }}">{{ $title }}</h3>
                    @if ($others !== [])
                        <span class="wf-shortcuts">
                            <button type="button" class="wf-link" wire:click="fillGroup({{ $i }}, '{{ $group }}', true)">{{ __('Tutti') }}<span class="sr-only">: {{ $title }}</span></button>
                            <button type="button" class="wf-link" wire:click="fillGroup({{ $i }}, '{{ $group }}', false)">{{ __('Nessuno') }}<span class="sr-only">: {{ $title }}</span></button>
                        </span>
                    @endif
                </div>
                <p class="adm-hint">{{ $hint }}</p>
                <div class="adm-chips" role="group" aria-labelledby="wf-{{ $group }}">
                    @forelse ($others as $j => $other)
                        <label @class(['adm-chip', 'wf-chip', 'is-inactive' => ! $other['is_active']]) wire:key="{{ $group }}-{{ $uid }}-{{ $other['uid'] }}">
                            @if ($group === 'next')
                                <input type="checkbox" value="{{ $other['uid'] }}" wire:model.live="rows.{{ $i }}.next">
                            @else
                                <input type="checkbox" value="{{ $uid }}" wire:model.live="rows.{{ $j }}.next">
                            @endif
                            <span class="adm-dot" style="background: {{ \App\Support\Color::normalize((string) $other['color']) ?? 'transparent' }}"></span>
                            {{ $names[$other['uid']] }}@if (! $other['is_active']) <small>{{ __('disattivato') }}</small>@endif
                        </label>
                    @empty
                        <span class="adm-hint">{{ __('Non ci sono altri stati.') }}</span>
                    @endforelse
                </div>
                @if ($group === 'next')
                    @error("rows.$i.next") <span class="field-error" role="alert">{{ $message }}</span> @enderror
                @endif
            </div>
        @endforeach

        <div class="wf-section">
            <div class="wf-section-head">
                <h3 id="wf-roles">{{ __('Chi può portare un\'anomalia in questo stato') }}</h3>
                <span class="wf-shortcuts">
                    <button type="button" class="wf-link" wire:click="fillGroup({{ $i }}, 'roles', true)">{{ __('Tutti') }}<span class="sr-only"> {{ __('i ruoli') }}</span></button>
                    <button type="button" class="wf-link" wire:click="fillGroup({{ $i }}, 'roles', false)">{{ __('Nessuno') }}<span class="sr-only"> {{ __('dei ruoli') }}</span></button>
                </span>
            </div>
            <p class="adm-hint">{{ __('Servono entrambe le cose: il ruolo abilitato qui e uno stato di partenza scelto in «Ci si arriva da».') }}</p>
            <div class="adm-chips" role="group" aria-labelledby="wf-roles">
                @foreach ($roles as $role => $roleLabel)
                    <label class="adm-chip" wire:key="role-{{ $uid }}-{{ $role }}"><input type="checkbox" value="{{ $role }}" wire:model.live="rows.{{ $i }}.roles"> {{ $roleLabel }}</label>
                @endforeach
            </div>
        </div>

        <details class="wf-section wf-advanced" wire:ignore.self wire:key="advanced-{{ $uid }}" @if (($errors->has("rows.$i.key") && $row['key'] !== '') || $errors->has("rows.$i.labels.*")) open @endif>
            <summary>{{ __('Avanzate: altre lingue e chiave') }}</summary>
            <div class="adm-form">
                @foreach ($locales as $code => $language)
                    @continue($code === $primaryLocale)
                    <x-admin.field :label="__('Nome (:language)', ['language' => $language])" for="wf-name-{{ $code }}" :error="'rows.'.$i.'.labels.'.$code"
                        :hint="__('Se lo lasci vuoto si usa il nome principale.')">
                        <input id="wf-name-{{ $code }}" type="text" maxlength="60" wire:model.live.blur="rows.{{ $i }}.labels.{{ $code }}" placeholder="{{ $row['labels'][$primaryLocale] ?? '' }}" autocomplete="off">
                    </x-admin.field>
                @endforeach
                <x-admin.field :label="__('Chiave')" for="wf-key" :error="'rows.'.$i.'.key'"
                    :hint="$row['id'] !== null ? __('Identifica lo stato per API e integrazioni: non si può cambiare dopo il salvataggio.') : __('Identifica lo stato per API e integrazioni. Si crea da sola dal nome; dopo il salvataggio non si potrà cambiare.')">
                    <input id="wf-key" type="text" maxlength="50" wire:model.live.blur="rows.{{ $i }}.key" @readonly($row['id'] !== null) spellcheck="false" autocomplete="off">
                </x-admin.field>
            </div>
        </details>

        <div class="wf-section wf-delete">
            <div>
                <h3>{{ __('Eliminare lo stato') }}</h3>
                <p class="adm-hint">
                    @if ($tickets > 0)
                        {{ \App\Support\Statuses\StatusSetRepository::inUseMessage($name, $tickets) }}
                    @elseif ($row['is_initial'])
                        {{ __('È lo stato delle nuove anomalie: prima scegline un altro.') }}
                    @else
                        {{ __('Spariscono anche i passaggi da e verso gli altri stati. Se vuoi solo non usarlo più, disattivalo.') }}
                    @endif
                </p>
                @error("rows.$i.id") <span class="field-error" role="alert">{{ $message }}</span> @enderror
            </div>
            <button type="button" class="btn btn-danger" wire:click="removeStatus({{ $i }})" @disabled($tickets > 0 || $row['is_initial'])
                    @if ($row['id'] !== null) wire:confirm="{{ __('Eliminare lo stato «:status» e tutti i suoi passaggi? Diventa definitivo quando salvi.', ['status' => $name]) }}" @endif>{{ __('Elimina stato') }}</button>
        </div>
    </div>
</section>
