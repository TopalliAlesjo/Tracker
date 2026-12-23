{{-- Installazione guidata (solo Tracker), con i componenti di Gestisci (x-admin.*). --}}
<div class="col-md-offset-1 col-md-10 col-xs-12 adm wf-install">
    <header class="adm-head">
        <div class="adm-head-text">
            <h1>{{ __('Installazione') }}</h1>
            <p>{{ $step === 'import' ? __('Copia dei dati dal vecchio tracker.') : __('Sei passi e Tracker è pronto da usare. Nulla è definitivo: si cambia tutto da Gestisci.') }}</p>
            @includeWhen($step === 'requirements', 'partials.languages')
        </div>
    </header>

    @php($current = array_search($step, array_keys($this::STEPS), true))
    <ol class="wf-steps">
        @foreach ($this::STEPS + ($origin === 'legacy' || $step === 'import' ? ['import' => __('Importazione')] : []) as $key => $label)
            @php($done = $step === 'import' ? $key !== 'import' : $loop->index < $current)
            <li @class(['is-active' => $step === $key, 'is-done' => $done]) @if ($step === $key) aria-current="step" @endif><span>@if ($done)<i class="fa fa-check" aria-hidden="true"></i>@else{{ $loop->iteration }}@endif</span> {{ __($label) }}</li>
        @endforeach
    </ol>

    @error('install')
        <div class="alert alert-danger" role="alert">{{ $message }}</div>
    @enderror
    @if ($step !== 'requirements')
        @error('token') <div class="alert alert-danger" role="alert">{{ $message }}</div> @enderror
    @endif

    @if ($step === 'requirements')
        @php($ready = ! in_array(false, array_column($requirements, 'ok'), true))
        <section class="wf-welcome" wire:key="step-requirements">
            <div class="wf-welcome-side">
                <img src="{{ asset('images/tracker-light.svg') }}" alt="" width="72" height="72">
                <h2>{{ __('Benvenuto in Tracker') }}</h2>
                <p>{{ __('Qualche domanda e sarà pronto per il tuo gruppo. Niente viene salvato fino all\'ultimo passo.') }}</p>
                <h3>{{ __('Tieni a portata di mano') }}</h3>
                <ul>
                    <li><i class="fa fa-globe" aria-hidden="true"></i><span>{{ __('L\'indirizzo con cui aprirete Tracker') }}</span></li>
                    <li><i class="fa fa-envelope-o" aria-hidden="true"></i><span>{{ __('I dati del server SMTP') }} <small>{{ __('Solo se vuoi le email') }}</small></span></li>
                    <li><i class="fa fa-exchange" aria-hidden="true"></i><span>{{ __('L\'accesso al database del vecchio tracker') }} <small>{{ __('Solo se importi le tue anomalie') }}</small></span></li>
                </ul>
            </div>
            <div class="wf-welcome-main">
                <div @class(['wf-verdict', 'is-bad' => ! $ready]) role="status">
                    <span><i class="fa {{ $ready ? 'fa-check' : 'fa-times' }}" aria-hidden="true"></i></span>
                    <div>
                        <h2>{{ $ready ? __('Il server è pronto') : __('Manca ancora qualcosa') }}</h2>
                        <p>{{ $ready ? __('Tutti i controlli sono superati.') : __('Sistema i punti in rosso, poi ripeti il controllo.') }}</p>
                    </div>
                </div>
                @error('requirements') <div class="alert alert-danger" role="alert">{{ $message }}</div> @enderror
                <ul class="wf-checks">
                    @foreach ($requirements as $group)
                        <li @class(['is-bad' => ! $group['ok']])>
                            <i class="fa {{ $group['icon'] }}" aria-hidden="true"></i>
                            <div>
                                <strong>{{ $group['title'] }}</strong>
                                <span>{{ $group['text'] }}</span>
                                @foreach ($group['problems'] as $problem)
                                    <small>{{ $problem }}</small>
                                @endforeach
                            </div>
                            <i class="fa {{ $group['ok'] ? 'fa-check-circle' : 'fa-times-circle' }} wf-check-mark" aria-hidden="true"></i>
                        </li>
                    @endforeach
                </ul>
                @if ($advice !== [])
                    <details class="wf-todo" @if (! $ready) hidden @endif>
                        <summary><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> <span>{{ __(':advice prima dell\'uso vero', ['advice' => count($advice) === 1 ? __('Una cosa da sistemare') : __(':count cose da sistemare', ['count' => count($advice)])]) }} <small>{{ __('Puoi installare lo stesso') }}</small></span></summary>
                        <ul>
                            @foreach ($advice as $item)
                                <li><strong>{{ $item['label'] }}</strong> {{ $item['text'] }} @if ($item['command'])<code>{{ $item['command'] }}</code>@endif</li>
                            @endforeach
                        </ul>
                    </details>
                @endif
                @if ($needsToken)
                    <x-admin.field :label="__('Codice di installazione')" for="token" error="token" :hint="__('Il valore di TRACKER_INSTALL_TOKEN nel file .env.')" required>
                        <input id="token" type="password" wire:model="token" wire:keydown.enter="prepareDatabase" autocomplete="off">
                    </x-admin.field>
                @endif
                <div class="wf-welcome-go">
                    @if ($ready)
                        <button type="button" class="btn btn-primary" wire:click="prepareDatabase" wire:loading.attr="disabled" wire:target="prepareDatabase">
                            <span wire:loading.remove wire:target="prepareDatabase">{{ __('Inizia l\'installazione') }} <i class="fa fa-arrow-right" aria-hidden="true"></i></span>
                            <span wire:loading wire:target="prepareDatabase"><i class="fa fa-spinner fa-spin" aria-hidden="true"></i> {{ __('Preparo il database…') }}</span>
                        </button>
                    @else
                        <button type="button" class="btn btn-primary" wire:click="$refresh" wire:loading.attr="disabled"><i class="fa fa-refresh" aria-hidden="true"></i> {{ __('Ripeti il controllo') }}</button>
                    @endif
                </div>
            </div>
        </section>
    @endif

    @if ($step === 'site')
        <form wire:submit="confirmSite" novalidate wire:key="step-site">
            <x-admin.card :title="__('Indirizzo di Tracker')" icon="fa-globe" :description="__('Dove le persone lo apriranno. I link nelle email partono da qui.')">
                @include('livewire.partials.system-settings-site')
                <x-slot:footer><button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Continua') }}</button></x-slot:footer>
            </x-admin.card>
        </form>
    @endif

    @if ($step === 'admin')
        <form wire:submit="confirmAdmin" novalidate wire:key="step-admin">
            <x-admin.card :title="__('Account amministratore')" icon="fa-user" :description="__('Potrà gestire stati, colori e workflow anche dopo l\'installazione.')">
                <div class="adm-form">
                    @foreach ([
                        'username' => [__('Nome utente'), 'text', 'username'],
                        'name' => [__('Nome vero'), 'text', 'name'],
                        'email' => ['Email', 'email', 'email'],
                        'password' => [__('Password (almeno 12 caratteri)'), 'password', 'new-password'],
                        'password_confirmation' => [__('Conferma password'), 'password', 'new-password'],
                    ] as $field => [$label, $type, $autocomplete])
                        <x-admin.field :label="$label" :for="$field" :error="$field" required :wide="$field === 'email'">
                            <input id="{{ $field }}" type="{{ $type }}" wire:model="{{ $field }}" autocomplete="{{ $autocomplete }}">
                        </x-admin.field>
                    @endforeach
                </div>
                <x-slot:footer>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Continua') }}</button>
                    <button type="button" class="btn btn-white" wire:click="back">{{ __('Indietro') }}</button>
                </x-slot:footer>
            </x-admin.card>
        </form>
    @endif

    @if ($step === 'mail')
        <form wire:submit="confirmMail" novalidate wire:key="step-mail">
            <x-admin.card title="Email" icon="fa-envelope-o" :description="__('Se le accendi servono i dati del server SMTP: continuando, Tracker prova a collegarsi.')">
                <div class="adm-stack">@include('livewire.partials.system-settings-mail')</div>
                <x-slot:footer>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Continua') }}</button>
                    <button type="button" class="btn btn-white" wire:click="back">{{ __('Indietro') }}</button>
                    @if ($mailMode !== 'none')
                        <button type="button" class="btn btn-white" wire:click="testMail" wire:loading.attr="disabled">{{ __('Invia una prova a :email', ['email' => $email]) }}</button>
                    @endif
                </x-slot:footer>
            </x-admin.card>
        </form>
    @endif

    @if ($step === 'data')
        <form wire:submit="confirmData" novalidate wire:key="step-data" class="adm-stack">
            <x-admin.card :title="__('Da dove si parte')" icon="fa-folder-open-o">
                <div class="adm-stack">
                    <div class="adm-choices">
                        <label class="adm-choice"><input type="radio" name="origin" value="new" wire:model.live="origin"><span><strong>{{ __('Comincio da zero') }}</strong><small>{{ __('Crei il primo progetto e sei pronto a segnalare.') }}</small></span></label>
                        <label class="adm-choice"><input type="radio" name="origin" value="legacy" wire:model.live="origin"><span><strong>{{ __('Arrivo da un altro tracker') }}</strong><small>{{ __('Anomalie, note, allegati, cronologia, utenti e progetti, con gli stessi numeri e stati.') }}</small></span></label>
                    </div>
                    @if ($origin === 'new')
                        <div class="adm-form">
                            <x-admin.field :label="__('Primo progetto')" for="projectName" error="projectName" :hint="__('Un prodotto, un cliente o un servizio.')" required><input id="projectName" type="text" maxlength="128" wire:model="projectName"></x-admin.field>
                            <x-admin.field :label="__('Categorie')" for="categories" error="categories" :hint="__('Separate da virgola, per esempio: Accesso, Fatture, Stampa.')" required><input id="categories" type="text" wire:model="categories"></x-admin.field>
                        </div>
                    @else
                        <p>{{ __('Tracker legge soltanto: nel vecchio tracker non cambia nulla. Se puoi, indica una copia del database o ferma il vecchio tracker, così nessuno aggiunge anomalie durante la copia.') }}</p>
                        <div class="adm-stack">@include('livewire.install.legacy-fields')</div>
                    @endif
                </div>
                @if ($origin === 'new' || $analysis === null)
                    <x-slot:footer>
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ $origin === 'new' ? __('Continua') : __('Verifica il collegamento') }}</button>
                        <button type="button" class="btn btn-white" wire:click="back">{{ __('Indietro') }}</button>
                    </x-slot:footer>
                @endif
            </x-admin.card>
            @if ($origin === 'legacy' && $analysis !== null)
                <x-admin.card :title="__('Trovato il vecchio tracker')" icon="fa-check-circle" :description="__('Controlla che i numeri siano quelli che ti aspetti.')">
                    <div class="adm-stack">
                        <ul class="wf-counts">
                            @foreach (['bug' => 'anomalie', 'bugnote' => 'note', 'bug_file' => 'allegati', 'project' => 'progetti', 'user' => 'utenti', 'category' => 'categorie', 'project_version' => 'versioni', 'tag' => 'etichette', 'custom_field' => 'campi personalizzati'] as $table => $label)
                                <li><strong>{{ \App\Support\Locales::number($analysis['counts'][$table] ?? 0) }}</strong> {{ __($label) }}</li>
                            @endforeach
                        </ul>
                        @if ($analysis['missing_files'] > 0)
                            <div class="alert alert-warning">
                                @if ($legacyFiles === '')
                                    {{ __('Allegati salvati su disco: :analysis. Senza la «Cartella degli allegati» non verranno copiati.', ['analysis' => $analysis['disk_files']]) }}
                                @else
                                    {{ __('Nella cartella indicata mancano almeno :analysis allegati: controlla che sia quella giusta, o verranno saltati.', ['analysis' => $analysis['missing_files']]) }}
                                @endif
                            </div>
                        @endif
                        <p class="adm-hint">{{ __('Gli utenti entrano con la password del vecchio tracker. Il tuo account resta quello che hai appena creato.') }}</p>
                    </div>
                    <x-slot:footer>
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('Continua') }}</button>
                        <button type="button" class="btn btn-white" wire:click="back">{{ __('Indietro') }}</button>
                    </x-slot:footer>
                </x-admin.card>
            @endif
        </form>
    @endif

    @if ($step === 'import')
        @include('livewire.install.import')
    @endif

    @if ($step === 'statuses')
        <x-admin.card :title="__('Stati delle anomalie')" icon="fa-random" wire:key="step-statuses"
            :description="__('Parti da questo insieme e adattalo, oppure lascialo com\'è: resta tutto modificabile da Gestisci → Stati e workflow.')">
            @if (count($presets) > 1)
                <x-admin.field :label="__('Insieme di partenza')" for="preset">
                    <div class="form-inline">
                        <select id="preset" wire:model="preset" data-ui-search="false">
                            @foreach ($presets as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <button type="button" class="btn btn-white" wire:click="loadPreset"
                                wire:confirm="{{ __('Sostituire gli stati attuali con quelli dell\'insieme scelto?') }}">{{ __('Carica') }}</button>
                    </div>
                </x-admin.field>
            @else
                <p>{{ __(':rows stati pronti all\'uso. Se non sai da dove cominciare, guarda la «Mappa» e completa l\'installazione.', ['rows' => count($rows)]) }}</p>
            @endif
        </x-admin.card>

        @if ($origin === 'legacy' && $analysis !== null)
            <x-admin.card :title="__('Corrispondenza con il vecchio tracker')" icon="fa-exchange" :flush="true" wire:key="status-map"
                :description="__('Dove finiscono le anomalie di ogni stato del vecchio tracker. Puoi anche riunire più stati in uno.')">
                <div class="adm-table-wrap">
                    <table class="adm-table">
                        <thead><tr><th scope="col">{{ __('Nel vecchio tracker') }}</th><th scope="col" class="is-num">{{ __('Anomalie') }}</th><th scope="col">{{ __('In Tracker') }}</th></tr></thead>
                        <tbody>
                            @foreach ($analysis['statuses'] as $status)
                                <tr wire:key="map-{{ $status['number'] }}">
                                    <th scope="row">{{ $status['number'] }}@if ($status['name']) <span class="adm-sub">{{ $status['name'] }}</span>@endif</th>
                                    <td class="is-num">{{ \App\Support\Locales::number($status['tickets']) }}</td>
                                    <td>
                                        <x-admin.field label="" :error="'statusMap.'.$status['number']">
                                            <select wire:model="statusMap.{{ $status['number'] }}" aria-label="{{ __('Stato di Tracker per lo stato :status del vecchio tracker', ['status' => $status['number']]) }}" data-ui-search="false">
                                                <option value="">{{ __('Scegli…') }}</option>
                                                @foreach ($names as $uid => $label)
                                                    <option value="{{ $uid }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </x-admin.field>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-admin.card>
        @endif

        @include('livewire.partials.status-editor')

        <div class="adm-savebar">
            <div class="adm-savebar-text" role="status">
                @if ($errors->any())
                    <strong class="wf-bad">{{ __('Correggi gli errori indicati nella pagina.') }}</strong>
                @else
                    {{ $origin === 'legacy' ? __('Quando gli stati ti vanno bene, avvia la copia dal vecchio tracker.') : __('Quando gli stati ti vanno bene, completa l\'installazione.') }}
                @endif
            </div>
            <button type="button" class="btn btn-white" wire:click="back">{{ __('Indietro') }}</button>
            <button type="button" class="btn btn-primary" wire:click="install" wire:loading.attr="disabled" wire:target="install">{{ $origin === 'legacy' ? __('Installa e importa') : __('Completa l\'installazione') }}</button>
        </div>
    @endif
</div>
