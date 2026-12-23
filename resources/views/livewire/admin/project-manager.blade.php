{{--
    Progetti (manage_proj_page.php, manage_proj_edit_page.php): elenco, nuovo progetto
    oppure un progetto aperto con le sue schede. Mai insieme.
--}}
@php($titles = ['list' => __('Progetti'), 'new' => __('Nuovo progetto'), 'detail' => isset($project) ? $project->name : ''])
@php($descriptions = [
	'list' => __('Ogni anomalia appartiene a un progetto. Qui li crei e scegli categorie, versioni e campi.'),
	'new' => __('Bastano un nome e un codice: categorie, versioni e persone si aggiungono subito dopo.'),
	'detail' => isset($project) ? $project->description : null,
])
<x-admin.page active="projects" :title="$titles[$screen]" :description="$descriptions[$screen]" :back="$screen === 'list' ? null : [route('admin.projects'), __('Torna ai progetti')]">
@if ($screen === 'list')
	<x-slot:actions>
		<a class="btn btn-primary" href="{{ route('admin.projects', ['project' => 'new']) }}"><i class="fa fa-plus" aria-hidden="true"></i> {{ __('Nuovo progetto') }}</a>
	</x-slot:actions>
@elseif ($screen === 'detail')
	<x-slot:actions>
@if ($project->code)
		<span class="adm-badge">{{ $project->code }}</span>
@endif
		<span class="adm-badge">{{ $project->is_private ? __('Privato') : __('Pubblico') }}</span>
		<span class="adm-badge {{ $project->is_active ? 'is-ok' : 'is-warn' }}">{{ $project->is_active ? __('Attivo') : __('Disattivato') }}</span>
	</x-slot:actions>
@endif

@if ($notice !== '')
	<div class="alert alert-success" role="status">{{ $notice }}</div>
@endif

@if ($screen === 'list')
	@include('livewire.admin.people.project-list')
@elseif ($screen === 'new')
	@include('livewire.admin.people.project-form', ['project' => null])
@else
@if ($justCreated && $active === 'general')
	@include('livewire.admin.people.project-steps')
@endif
	<div class="adm-segments people-tabs" role="tablist" aria-label="{{ __('Parti del progetto') }}">
@foreach (\App\Livewire\Admin\ProjectManager::TABS as $key => $label)
		<button type="button" role="tab" id="tab-{{ $key }}" aria-controls="project-panel" aria-selected="{{ $active === $key ? 'true' : 'false' }}" wire:click="showTab('{{ $key }}')">{{ __($label) }}@isset($tabCounts[$key]) <span class="people-count">{{ $tabCounts[$key] }}</span>@endisset</button>
@endforeach
	</div>
	<div id="project-panel" role="tabpanel" aria-labelledby="tab-{{ $active }}" class="adm-stack" wire:key="panel-{{ $active }}">
@if ($active === 'general')
		@include('livewire.admin.people.project-numbers')
		@include('livewire.admin.people.project-form')
@else
		@include('livewire.admin.people.project-'.$active)
@endif
	</div>
@endif
</x-admin.page>
