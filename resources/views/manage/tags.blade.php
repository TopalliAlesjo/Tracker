{{-- manage_tags_page.php: elenco oppure modulo. --}}
@extends('layouts.app', ['inlineErrors' => true])

@section('content')
@if ($showForm)
<x-admin.page active="tags" :title="$editing ? __('Modifica etichetta') : __('Nuova etichetta')" :description="__('Una parola chiave da mettere sulle anomalie per ritrovarle insieme, per esempio «regressione» o «cliente-vip».')" :back="[route('manage.tags'), __('Torna alle etichette')]">
	<form id="manage-tags-form" class="adm-card" method="post" action="{{ $editing ? route('manage.tags.update', $editing) : route('manage.tags.store') }}">
		@csrf
@if ($editing)
		@method('PUT')
@endif
		<div class="adm-card-body adm-form">
			<x-admin.field :label="__('Nome')" for="tag-name" required error="name" :hint="__('Breve e unico. Non può contenere virgole.')">
				<input type="text" id="tag-name" name="name" value="{{ old('name', $editing?->name) }}" maxlength="100" required autofocus>
			</x-admin.field>
			<x-admin.field :label="__('Dove si può usare')" for="tag-project" error="project_id" :hint="__('Un\'etichetta di un solo progetto non viene proposta negli altri.')">
				<select id="tag-project" name="project_id" data-ui-search="false">
					<option value="">{{ __('In tutti i progetti') }}</option>
@foreach ($projects as $project)
					<option value="{{ $project->id }}" @selected((string) old('project_id', $editing?->project_id) === (string) $project->id)>{{ __('Solo in :project', ['project' => $project->name]) }}</option>
@endforeach
				</select>
			</x-admin.field>
			<x-admin.field :label="__('Descrizione')" for="tag-description" error="description" :hint="__('Facoltativa: spiega agli altri quando usarla.')" wide>
				<textarea id="tag-description" name="description" rows="3" maxlength="1000">{{ old('description', $editing?->description) }}</textarea>
			</x-admin.field>
		</div>
		<div class="adm-card-foot">
			<button type="submit" class="btn btn-primary">{{ $editing ? __('Salva etichetta') : __('Crea etichetta') }}</button>
			<a class="btn btn-white" href="{{ route('manage.tags') }}">{{ __('Annulla') }}</a>
		</div>
	</form>
</x-admin.page>
@else
<x-admin.page active="tags" :title="__('Etichette')" :description="__('Parole chiave da mettere sulle anomalie per raggrupparle e ritrovarle, anche tra progetti diversi.')">
@if ($canManage)
	<x-slot:actions><a class="btn btn-primary" href="{{ route('manage.tags', ['new' => 1]) }}"><i class="fa fa-plus" aria-hidden="true"></i>{{ __('Nuova etichetta') }}</a></x-slot:actions>
@endif
@if (session('tag-status'))
	<div class="alert alert-success" role="status">{{ session('tag-status') }}</div>
@endif
@if ($tags->total() === 0 && $search === '')
	<x-admin.card flush>
		<x-admin.empty icon="fa-tags" :title="__('Ancora nessuna etichetta')">{{ __('Le etichette servono a trovare in un colpo solo anomalie che hanno qualcosa in comune, per esempio «regressione» o «da-documentare».') }}
@if ($canManage)
			<x-slot:actions><a class="btn btn-primary" href="{{ route('manage.tags', ['new' => 1]) }}">{{ __('Crea la prima etichetta') }}</a></x-slot:actions>
@endif
		</x-admin.empty>
	</x-admin.card>
@else
	<x-admin.card flush>
		<form class="adm-toolbar" method="get" action="{{ route('manage.tags') }}" role="search">
			<input type="search" name="q" value="{{ $search }}" placeholder="{{ __('Cerca per nome o descrizione') }}" aria-label="{{ __('Cerca un\'etichetta') }}">
			<button type="submit" class="btn btn-white">{{ __('Cerca') }}</button>
@if ($search !== '')
			<a class="btn btn-white" href="{{ route('manage.tags') }}">{{ __('Mostra tutte') }}</a>
@endif
			<span class="adm-spacer"></span>
			<span class="adm-hint">{{ trans_choice(':count etichetta|:count etichette', $tags->total()) }}</span>
		</form>
@if ($tags->isEmpty())
		<x-admin.empty icon="fa-search" :title="__('Nessuna etichetta trovata')">{{ __('Nessun nome e nessuna descrizione contiene «:search».', ['search' => $search]) }}</x-admin.empty>
@else
		<div class="adm-table-wrap">
		<table class="adm-table">
			<thead><tr><th scope="col">{{ __('Etichetta') }}</th><th scope="col">{{ __('Dove si usa') }}</th><th scope="col">{{ __('Anomalie') }}</th><th scope="col">{{ __('Creata da') }}</th>@if ($canManage)<th scope="col"><span class="sr-only">{{ __('Azioni') }}</span></th>@endif</tr></thead>
			<tbody>
@foreach ($tags as $tag)
@php($hidden = $tag->tickets_count - $tag->visible_count)
				<tr>
					<td><a class="adm-main" href="{{ route('tags.show', $tag) }}">{{ $tag->name }}</a>@if ($tag->description)<span class="adm-sub">{{ \Illuminate\Support\Str::limit($tag->description, 90) }}</span>@endif</td>
					<td>{{ $tag->project->name ?? __('Tutti i progetti') }}</td>
					<td>@if ($tag->visible_count > 0)<a href="{{ route('tickets.index', ['temporary' => 'y', 'tag_string' => $tag->name, 'status' => [0], 'project_id' => [0]]) }}">{{ trans_choice(':count anomalia|:count anomalie', $tag->visible_count) }}</a>@else<span class="adm-sub">{{ __('Nessuna') }}</span>@endif</td>
					<td>{{ $tag->user ? ($tag->user->name ?: $tag->user->username) : '—' }}<span class="adm-sub">{{ \App\Support\LocalTime::format($tag->created_at, 'd/m/Y') }}</span></td>
@if ($canManage)
					<td>
						<div class="adm-actions">
							<a class="btn btn-white btn-sm" href="{{ route('manage.tags', ['edit' => $tag->id]) }}" aria-label="{{ __('Modifica :tag', ['tag' => $tag->name]) }}">{{ __('Modifica') }}</a>
							<form method="post" action="{{ route('manage.tags.destroy', $tag) }}" data-confirm="{{ __('Eliminare l\'etichetta «:tag»? :hidden Non si può annullare.', ['tag' => $tag->name, 'hidden' => $tag->tickets_count === 0 ? __('Nessuna anomalia la usa.') : ($tag->tickets_count === 1 ? __('Verrà tolta da 1 anomalia') : __('Verrà tolta da :count anomalie', ['count' => $tag->tickets_count])).($hidden > 0 ? ' '.__('(alcune in progetti che non vedi)') : '').__('. Le anomalie restano.')]) }}">@csrf @method('DELETE')<button type="submit" class="btn btn-danger btn-sm" aria-label="{{ __('Elimina :tag', ['tag' => $tag->name]) }}">{{ __('Elimina') }}</button></form>
						</div>
					</td>
@endif
				</tr>
@endforeach
			</tbody>
		</table>
		</div>
@if ($tags->hasPages())
		<div class="adm-card-foot">
			<span class="adm-hint">{{ __('Pagina :currentPage di :lastPage', ['currentPage' => $tags->currentPage(), 'lastPage' => $tags->lastPage()]) }}</span>
			<span class="adm-spacer"></span>
@if ($tags->previousPageUrl())
			<a class="btn btn-white btn-sm" href="{{ $tags->previousPageUrl() }}">{{ __('Precedente') }}</a>
@endif
@if ($tags->nextPageUrl())
			<a class="btn btn-white btn-sm" href="{{ $tags->nextPageUrl() }}">{{ __('Successiva') }}</a>
@endif
		</div>
@endif
@endif
	</x-admin.card>
@endif
</x-admin.page>
@endif
@endsection
