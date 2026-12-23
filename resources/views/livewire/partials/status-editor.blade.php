{{--
    Editor dell'insieme di stati (trait App\Livewire\Concerns\EditsStatusSet), usato dal
    pannello e dall'installazione. Ogni vista è in un partial status-editor-*.
    Variabili: vedi EditsStatusSet::editorViewData().
--}}
@assets
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}" src="{{ asset('js/admin-workflow.js') }}?v={{ filemtime(public_path('js/admin-workflow.js')) }}"></script>
@endassets

<div class="wf" x-data="workflowEditor">
    @if ($errors->has('rows') && ! ($conflict ?? false))
        <div class="alert alert-danger" role="alert">
            @foreach ($errors->get('rows') as $message)
                <p>{{ $message }}</p>
            @endforeach
        </div>
    @endif

    @if ($rowErrors !== [])
        <div class="alert alert-danger" role="alert">
            <strong>{{ __('Alcuni stati hanno dati non validi') }}</strong>
            <ul class="wf-notices">
                @foreach ($rowErrors as $uid => $messages)
                    <li wire:key="error-{{ $uid }}">
                        <span><strong>{{ $names[$uid] }}</strong>: {{ implode(' ', $messages) }}</span>
                        <button type="button" class="wf-link" wire:click="openStatus('{{ $uid }}')">{{ __('Correggi') }}<span class="sr-only"> {{ $names[$uid] }}</span></button>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Gli avvisi dello stato aperto sono già dentro il suo dettaglio. --}}
    @php($listed = array_values(array_filter($issues, fn (array $issue): bool => $tab !== 'stati' || $issue['uid'] !== $selected)))
    @if ($listed !== [])
        <details class="alert alert-warning wf-issues" wire:ignore.self @if (count($listed) <= 3) open @endif>
            <summary>{{ count($listed) === 1 ? __('1 cosa da verificare nel percorso') : __(':count cose da verificare nel percorso', ['count' => count($listed)]) }}</summary>
            <ul class="wf-notices">
                @foreach ($listed as $issue)
                    <li wire:key="issue-{{ $issue['uid'] }}-{{ $issue['code'] }}">
                        <span><strong>{{ $issue['message'] }}</strong> {{ $issue['help'] }}</span>
                        <button type="button" class="wf-link" wire:click="openStatus('{{ $issue['uid'] }}')">{{ __('Apri') }}<span class="sr-only"> {{ $names[$issue['uid']] }}</span></button>
                    </li>
                @endforeach
            </ul>
        </details>
    @endif

    <div class="adm-segments wf-views" role="group" aria-label="{{ __('Vista') }}">
        @foreach ([
            'stati' => ['fa-list-ul', __('Stati')],
            'mappa' => ['fa-sitemap', __('Mappa')],
            'prova' => ['fa-flask', __('Prova')],
            'tabella' => ['fa-table', __('Tabella completa')],
        ] as $name => [$icon, $label])
            <button type="button" wire:click="showTab('{{ $name }}')" aria-pressed="{{ $tab === $name ? 'true' : 'false' }}"><i class="fa {{ $icon }}" aria-hidden="true"></i> {{ $label }}</button>
        @endforeach
    </div>

    <div class="wf-view" wire:key="view-{{ $tab }}">
        @include('livewire.partials.status-editor-'.$tab)
    </div>
</div>
