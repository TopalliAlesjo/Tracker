{{-- Quali progetti vede: per i clienti un interruttore per progetto e, aperto, i suoi limiti. --}}
<x-admin.card :title="__('Quali progetti vede')" icon="fa-folder-open-o" :flush="! $seesEverything && $projects->isNotEmpty()">
@if ($seesEverything)
	<p>{{ __('Vede') }} <strong>{{ __('tutti i progetti attivi') }}</strong>{{ __(', anche quelli che creerai in futuro: non c\'è niente da scegliere.') }}</p>
@elseif ($projects->isEmpty())
	<x-admin.empty icon="fa-folder-open-o" :title="__('Non ci sono ancora progetti')">
		{{ __('Un cliente vede solo i progetti che gli assegni: creane uno, poi torna qui.') }}
@can('projects.manage')
		<x-slot:actions><a class="btn btn-white" href="{{ route('admin.projects', ['project' => 'new']) }}">{{ __('Crea un progetto') }}</a></x-slot:actions>
@endcan
	</x-admin.empty>
@else
	<div class="adm-toolbar">
		<span class="people-grow" role="status">{{ __('Scelti:') }} <strong>{{ $enabledCount }}</strong> {{ __('di :projects. I sottoprogetti si scelgono uno per uno.', ['projects' => $projects->count()]) }}</span>
@if ($projects->count() > 6)
		<input type="search" wire:model.live.debounce.250ms="projectSearch" placeholder="{{ __('Cerca un progetto') }}" aria-label="{{ __('Cerca un progetto') }}">
@endif
@if ($copyCandidates->isNotEmpty())
		<div class="adm-actions">
			<select id="u-copy" wire:model.live="copyFrom" data-ui-search="false" aria-label="{{ __('Copia gli accessi da un altro cliente') }}">
				<option value="">{{ __('Copia da un altro cliente…') }}</option>
@foreach ($copyCandidates as $candidate)
				<option value="{{ $candidate->id }}">{{ $candidate->name }} ({{ $candidate->username }})</option>
@endforeach
			</select>
			<button type="button" class="btn btn-white" wire:click="copyAccess" @disabled($copyFrom === '')
				@if ($enabledCount > 0) wire:confirm="{{ __('Sostituire i progetti scelti e i loro limiti con quelli dell\'altro utente?') }}" @endif>{{ __('Copia') }}</button>
		</div>
@endif
	</div>
	<ul class="people-projects">
@forelse ($shownProjects as $project)
@php($row = $rows[$project->id])
@php($effective = $row['role'] !== '' ? $row['role'] : $role)
@php($privateByRole = \App\Support\Roles::allows($effective, 'notes.private'))
		<li wire:key="access-{{ $project->id }}" @class(['is-on' => $row['enabled']])>
			<div class="people-project-head">
				<x-admin.switch :label="$project->name" wire:model.live="access.{{ $project->id }}.enabled" :hint="$project->parent ? __('Sottoprogetto di :name', ['name' => $project->parent->name]) : null" />
@unless ($project->is_active)
				<span class="adm-badge is-warn">{{ __('Progetto disattivato: non lo vede nessuno') }}</span>
@endunless
			</div>
@if ($row['enabled'])
			<div class="people-project-options">
				<x-admin.field :label="__('Ruolo in questo progetto')" for="a-role-{{ $project->id }}" :error="'access.'.$project->id.'.role'">
					<select id="a-role-{{ $project->id }}" wire:model.live="access.{{ $project->id }}.role" data-ui-search="false">
						<option value="">{{ __('Come sempre (:role)', ['role' => \App\Support\Roles::label($role)]) }}</option>
@foreach ($roles as $item)
@if ($item['allowed'] || $row['role'] === $item['key'])
						<option value="{{ $item['key'] }}">{{ $item['label'] }}</option>
@endif
@endforeach
					</select>
				</x-admin.field>
				<x-admin.field :label="__('Versione')" for="a-version-{{ $project->id }}" :error="'access.'.$project->id.'.version'">
					<select id="a-version-{{ $project->id }}" wire:model.live="access.{{ $project->id }}.version" data-ui-search="false" @disabled($project->versions->isEmpty())>
						<option value="">{{ $project->versions->isEmpty() ? __('Il progetto non ha versioni') : __('Tutte le versioni') }}</option>
@foreach ($project->versions as $version)
						<option value="{{ $version->id }}">{{ __('Solo :version', ['version' => $version->name]) }}</option>
@endforeach
					</select>
				</x-admin.field>
				<x-admin.switch :label="__('Vede solo le sue anomalie')" :hint="__('Quelle aperte dagli altri restano nascoste.')" wire:model.live="access.{{ $project->id }}.own" />
@if ($privateByRole)
				<x-admin.switch :label="__('Vede le note private')" :hint="__('Il ruolo scelto le vede già.')" disabled checked wire:key="private-role-{{ $project->id }}" />
@else
				<x-admin.switch :label="__('Vede le note private')" :hint="__('Sono le note interne del gruppo: di solito un cliente non le vede.')" wire:model.live="access.{{ $project->id }}.private" wire:key="private-own-{{ $project->id }}" />
@endif
			</div>
@endif
		</li>
@empty
		<li class="people-none">{{ __('Nessun progetto contiene «:projectSearch».', ['projectSearch' => $projectSearch]) }}</li>
@endforelse
	</ul>
@endif
</x-admin.card>
