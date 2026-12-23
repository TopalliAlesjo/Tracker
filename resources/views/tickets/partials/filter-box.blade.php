{{-- Riquadro «Filtri» di view_all_bug_page.php (filter_draw_selection_area + filter_form_draw_inputs). --}}
@php
    use App\Support\Fields;
    use App\Support\Tickets\IssueFilter;
    use App\Support\Ui\TicketUi;
    $any = [IssueFilter::ANY => __('[qualsiasi]')];
    $userOptions = fn ($users, bool $none = true) => $any + ($none ? [IssueFilter::NONE => __('[nessuno]')] : []) + [IssueFilter::MYSELF => __('[me stesso]')] + $users->mapWithKeys(fn ($u) => [$u->id => TicketUi::userOption($u)])->all();
    $named = fn ($names) => ['0' => __('[qualsiasi]'), (string) IssueFilter::NONE => __('[nessuno]')] + collect($names)->mapWithKeys(fn ($n) => [$n => $n])->all();
    $collapsedFilter = str_contains((string) ($_COOKIE['TRACKER_COLLAPSE_SETTINGS'] ?? ''), 'filter:1');
    $resetUrl = route('tickets.filter', ['type' => 0]);
@endphp
<div class="col-md-12 col-xs-12">
	<div class="filter-box">
		<div id="filter" class="widget-box widget-color-blue2 {{ $collapsedFilter ? 'collapsed' : '' }}">
		<div class="widget-header widget-header-small">
			<h4 class="widget-title lighter">
<i class="fa fa-filter ace-icon" ></i>{{ __('Filtri') }}			</h4>
			<div class="widget-toolbar">
				@if ($canPermalink || $savedFilters->isNotEmpty())
					<div class="widget-menu">
						<a href="#" data-action="settings" data-toggle="dropdown">
							<i class="fa fa-bars ace-icon bigger-125" ></i>						</a>
						<ul class="dropdown-menu dropdown-menu-right dropdown-yellow dropdown-caret dropdown-closer">
							@if ($canPermalink)<li><a href="{{ route('tickets.filters.permalink', $temporary ? ['filter' => $temporary] : []) }}"><i class="fa fa-link ace-icon" ></i>&#160;&#160;{{ __('Crea link permanente') }}</a></li>@endif
							@if ($savedFilters->isNotEmpty())<li><a href="{{ route('tickets.filters.index') }}"><i class="fa fa-wrench ace-icon" ></i>&#160;&#160;{{ __('Gestione filtri') }}</a></li>@endif
							@if ($temporary)<li><a href="{{ route('tickets.filter', ['type' => 4, 'filter' => $temporary]) }}"><i class="fa fa-thumb-tack ace-icon" ></i>&#160;&#160;{{ __('Imposta come filtro persistente') }}</a></li>@endif
						</ul>
					</div>
				@endif
				<a id="filter-toggle" data-action="collapse" href="#">
					<i class="fa {{ $collapsedFilter ? 'fa-chevron-down' : 'fa-chevron-up' }} 1 ace-icon bigger-125" ></i>				</a>
			</div>
			<div id="filter-bar-queries" class="widget-toolbar no-border" style="display: {{ $collapsedFilter ? 'block' : 'none' }}">
				<div class="widget-menu margin-left-8">
					@if ($temporary)
					<a class="btn btn-primary btn-white btn-round btn-xs" title="{{ __('Imposta come filtro persistente') }}" href="{{ route('tickets.filter', ['type' => 4, 'filter' => $temporary]) }}"><i class="fa fa-thumb-tack ace-icon" ></i></a>
					@endif
					<a class="btn btn-sm btn-primary btn-white btn-round filter-reset"
					   title="{{ __('Annulla filtro') }}"
					   href="{{ $resetUrl }}">
						<i class="fa fa-times ace-icon" ></i>						{{ __('Reimposta') }}					</a>
				</div>
				@if ($savedFilters->isNotEmpty())
				<div class="widget-menu hidden-xs">
					<form method="get" action="{{ route('tickets.filter') }}">
						<input type="hidden" name="type" value="3" />
						<select id="filter-bar-query-id" class="input-xs" name="source_query_id" data-ui-search="false">
							<option value="-1">&nbsp;</option>
							@foreach ($savedFilters as $saved)<option value="{{ $saved->id }}" @selected($saved->id === $sourceFilterId)>{{ $saved->name }}</option>@endforeach
						</select>
					</form>
				</div>
				@endif
				<div class="widget-menu margin-right-8">
					<form method="post" action="{{ route('tickets.filter.post') }}">
						@csrf
						<input type="hidden" name="type" value="2" />
						<input id="filter-bar-search-txt" type="text" size="16" class="input-xs"
							   placeholder="{{ __('Ricerca') }}"
							   name="search"
							   value="{{ $filter['search'] }}" />
						<button id="filter-bar-search-btn" type="submit" name="filter_submit" class="btn btn-primary btn-white btn-round btn-xs"
								title="{{ __('Applica il filtro') }}">
							<i class="fa fa-search ace-icon" ></i>						</button>
					</form>
				</div>
			</div>
		</div>
		<div class="widget-body">
			<div class="widget-toolbox padding-4 clearfix">
				<div class="btn-toolbar">
					<div class="form-inline">
						<div class="btn-group pull-left">
							@if ($temporary)
							<a class="btn btn-sm btn-primary btn-white btn-round" href="{{ route('tickets.filter', ['type' => 4, 'filter' => $temporary]) }}">
								<i class="fa fa-thumb-tack ace-icon" ></i>								{{ __('Persistono') }}							</a>
							@endif
							<a class="btn btn-sm btn-primary btn-white btn-round" href="{{ $resetUrl }}">
								<i class="fa fa-times ace-icon" ></i>								{{ __('Reimposta') }}							</a>
							@if ($canCreateFilters)
							<a class="btn btn-sm btn-primary btn-white btn-round" href="{{ route('tickets.filters.create', $temporary ? ['filter' => $temporary] : []) }}">
								<i class="fa fa-floppy-o ace-icon" ></i>								{{ __('Salva') }}							</a>
							@endif
						</div>
						@if ($savedFilters->isNotEmpty())
						<form id="filter-queries-form" class="form-inline pull-left padding-left-8"  method="get" name="list_queries_open" action="{{ route('tickets.filter') }}">
							<input type="hidden" name="type" value="3" />
							<label>{{ __('Carica') }}
								<select class="input-s" name="source_query_id" data-ui-search="false">
									<option value="-1">&nbsp;</option>
									@foreach ($savedFilters as $saved)<option value="{{ $saved->id }}" @selected($saved->id === $sourceFilterId)>{{ $saved->name }}</option>@endforeach
								</select>
							</label>
						</form>
						@endif
					</div>
				</div>
			</div>
			<form method="post" name="filters_open" id="filters_form_open" action="{{ route('tickets.filter.post') }}">
				@csrf
				<input type="hidden" name="type" value="1" />
				<input type="hidden" name="view_type" value="advanced" />
			<div class="widget-main no-padding">
				<div class="table-responsive">
					<div class="issue-filters"><div class="filter-grid"><fieldset class="filter-field"><legend>{{ __('Stato') }}</legend><div id="show_status_filter_target">
@include('tickets.partials.multi', ['name' => 'status', 'options' => $any + $options['statuses']->mapWithKeys(fn ($s) => [$s->id => $s->label()])->all(), 'selected' => $filter['status']])
</div></fieldset><fieldset class="filter-field"><legend>{{ __('Assegnata a') }}</legend><div id="handler_id_filter_target">
@include('tickets.partials.multi', ['name' => 'handler_id', 'options' => $userOptions($options['handlers']), 'selected' => $filter['handler_id']])
</div></fieldset><fieldset class="filter-field"><legend>{{ __('Segnalata da') }}</legend><div id="reporter_id_filter_target">
@include('tickets.partials.multi', ['name' => 'reporter_id', 'options' => $userOptions($options['reporters'], false), 'selected' => $filter['reporter_id']])
</div></fieldset><fieldset class="filter-field"><legend>{{ __('Categoria') }}</legend><div id="show_category_filter_target">
@include('tickets.partials.multi', ['name' => 'category_id', 'options' => $named($options['categories']), 'selected' => $filter['category_id'] === [] ? ['0'] : $filter['category_id']])
</div></fieldset><fieldset class="filter-field"><legend>{{ __('Priorità') }}</legend><div id="show_priority_filter_target">
@include('tickets.partials.multi', ['name' => 'priority', 'options' => $any + Fields::priorities(), 'selected' => $filter['priority']])
</div></fieldset><fieldset class="filter-field"><legend>{{ __('Gravità') }}</legend><div id="show_severity_filter_target">
@include('tickets.partials.multi', ['name' => 'severity', 'options' => $any + Fields::severities(), 'selected' => $filter['severity']])
</div></fieldset></div><details class="filter-more"><summary>{{ __('Altri filtri e opzioni di visualizzazione') }}</summary><section class="filter-section filter-section-criteria" aria-labelledby="filter-heading-criteria"><h3 id="filter-heading-criteria">{{ __('Criteri aggiuntivi') }}</h3><div class="filter-grid"><fieldset class="filter-field"><legend>{{ __('Progetto') }}</legend><div id="project_id_filter_target">
		<select class="input-xs"  multiple="multiple" size="10" name="project_id[]">
			<option value="-3" @selected(in_array(IssueFilter::CURRENT, $filter['project_id'], true))>{{ __('[attuale]') }}</option>
			<option value="0" @selected(in_array(IssueFilter::ANY, $filter['project_id'], true))>{{ __('Tutti i progetti') }}</option>
@foreach ($options['projects'] as [$project, $depth])
<option value="{{ $project->id }}" @selected(in_array($project->id, $filter['project_id'], true))>{!! str_repeat('&nbsp;', 4 * $depth) !!}{{ $project->name }}</option>
@endforeach
		</select>
</div></fieldset><fieldset class="filter-field"><legend>{{ __('Visibilità') }}</legend><div id="view_state_filter_target">
		<select class="input-xs" name="view_state">
			<option value="0" @selected($filter['view_state'] === 0)>{{ __(__('[qualsiasi]')) }}</option><option value="10" @selected($filter['view_state'] === 10)>{{ __('pubblico') }}</option><option value="50" @selected($filter['view_state'] === 50)>{{ __('privato') }}</option>		</select>
</div></fieldset><fieldset class="filter-field"><legend>{{ __('Motivazione') }}</legend><div id="show_resolution_filter_target">
@include('tickets.partials.multi', ['name' => 'resolution', 'options' => $any + \App\Support\Fields::labels('resolutions'), 'selected' => $filter['resolution']])
</div></fieldset><fieldset class="filter-field"><legend>{{ __('Riproducibilità') }}</legend><div id="show_reproducibility_filter_target">
@include('tickets.partials.multi', ['name' => 'reproducibility', 'options' => $any + \App\Support\Fields::labels('reproducibilities'), 'selected' => $filter['reproducibility']])
</div></fieldset><fieldset class="filter-field"><legend>{{ __('Sotto controllo da') }}</legend><div id="user_monitor_filter_target">
@include('tickets.partials.multi', ['name' => 'monitor_user_id', 'options' => $userOptions($options['people']), 'selected' => $filter['monitor_user_id']])
</div></fieldset><fieldset class="filter-field"><legend>{{ __('Nota di') }}</legend><div id="note_user_id_filter_target">
@include('tickets.partials.multi', ['name' => 'note_user_id', 'options' => $userOptions($options['people']), 'selected' => $filter['note_user_id']])
</div></fieldset><fieldset class="filter-field"><legend>{{ __('In primo piano') }}</legend><div id="sticky_issues_filter_target">
			<input type="hidden" name="sticky" value="0">
			<label>
				<input class="input-xs ace" type="checkbox" name="sticky" value="on" @checked($filter['sticky']) />
				<span class="lbl"></span>
			</label>
</div></fieldset><fieldset class="filter-field"><legend>{{ __('Tipo di corrispondenza') }}</legend><div id="match_type_filter_target">
		<select class="input-xs"  multiple="multiple" size="10" name="match_type">
			<option value="0" @selected($filter['match_type'] === 0)>{{ __('[Tutte le condizioni]') }}</option>
			<option value="1" @selected($filter['match_type'] === 1)>{{ __('[Qualsiasi condizione]') }}</option>
		</select>
</div></fieldset><fieldset class="filter-field filter-field-wide"><legend>{{ __('Etichette') }}</legend><div id="tag_string_filter_target">		<input type="hidden" id="tag_separator" value="," />
		<input class="input-xs" type="text" name="tag_string" id="tag_string" size="25" value="{{ $filter['tag_string'] }}" />
		<select class="input-xs" tabindex="1" name="tag_select" id="tag_select" data-ui-search="false">
			<option value="0">{{ __('Etichette esistenti') }}</option>@foreach ($options['tags'] as $tag)<option value="{{ $tag->id }}" title="{{ $tag->description }}">{{ $tag->name }}</option>@endforeach		</select>
</div></fieldset><fieldset class="filter-field filter-field-wide"><legend>{{ __('Relazioni') }}</legend><div id="relationship_type_filter_target"><select class="input-xs" name="relationship_type">
@foreach ([-1 => __('[qualsiasi]'), -2 => __('[nessuno]'), 2 => __('madre di'), 3 => __('figlia di'), 0 => __('duplicato di'), 4 => __('duplicata da'), 1 => __('in relazione con')] as $value => $label)
<option value="{{ $value }}" @selected($filter['relationship_type'] === $value)>{{ $label }}</option>
@endforeach
</select>
<input class="input-xs" type="text" name="relationship_bug" size="5" maxlength="10" value="{{ $filter['relationship_bug'] }}" /></div></fieldset></div></section><section class="filter-section filter-section-dates" aria-labelledby="filter-heading-dates"><h3 id="filter-heading-dates">{{ __('Intervalli di date') }}</h3><div class="filter-grid"><fieldset class="filter-field filter-field-wide"><legend>{{ __('Filtra per data di invio') }}</legend><div id="do_filter_by_date_filter_target">
@include('tickets.partials.date-range', ['flag' => 'filter_by_date', 'id' => 'use_date_filters', 'label' => __('Filtra per data di invio'), 'prefix' => '', 'startField' => 'start_date', 'endField' => 'end_date'])
</div></fieldset><fieldset class="filter-field filter-field-wide"><legend>{{ __('Filtro per Data Ultimo Aggiornamento') }}</legend><div id="do_filter_by_last_updated_date_filter_target">
@include('tickets.partials.date-range', ['flag' => 'filter_by_last_updated_date', 'id' => 'use_last_updated_date_filters', 'label' => __('Filtro per Data Ultimo Aggiornamento'), 'prefix' => 'last_updated_', 'startField' => 'last_updated_start_date', 'endField' => 'last_updated_end_date'])
</div></fieldset></div></section><section class="filter-section filter-section-additional" aria-labelledby="filter-heading-additional"><h3 id="filter-heading-additional">{{ __('Versioni e campi aggiuntivi') }}</h3><div class="filter-grid"><fieldset class="filter-field"><legend>{{ __('Versione del prodotto') }}</legend><div id="show_version_filter_target">
@include('tickets.partials.multi', ['name' => 'version', 'options' => $named($options['versions']), 'selected' => $filter['version'] === [] ? ['0'] : $filter['version']])
</div></fieldset><fieldset class="filter-field"><legend>{{ __('Risolta nella versione') }}</legend><div id="show_fixed_in_version_filter_target">
@include('tickets.partials.multi', ['name' => 'fixed_in_version', 'options' => $named($options['versions']), 'selected' => $filter['fixed_in_version'] === [] ? ['0'] : $filter['fixed_in_version']])
</div></fieldset><fieldset class="filter-field"><legend>{{ __('Assegnata alla versione') }}</legend><div id="show_target_version_filter_target">
@include('tickets.partials.multi', ['name' => 'target_version', 'options' => $named($options['versions']), 'selected' => $filter['target_version'] === [] ? ['0'] : $filter['target_version']])
</div></fieldset></div></section><section class="filter-section filter-section-display" aria-labelledby="filter-heading-display"><h3 id="filter-heading-display">{{ __('Visualizzazione e ordinamento') }}</h3><div class="filter-grid"><fieldset class="filter-field"><legend>{{ __('Mostra') }}</legend><div id="per_page_filter_target">
		<input class="input-xs" type="text" name="per_page" size="3" maxlength="7" value="{{ $filter['per_page'] }}" />
</div></fieldset><fieldset class="filter-field"><legend>{{ __('Evidenzia modifiche (ore)') }}</legend><div id="highlight_changed_filter_target">
			<input class="input-xs" type="text" name="highlight_changed" size="3" maxlength="7" value="{{ $filter['highlight_changed'] }}" />
</div></fieldset><fieldset class="filter-field filter-field-wide"><legend>{{ __('Ordina per') }}</legend><div id="show_sort_filter_target">@for ($i = 0; $i < 2; $i++)<div class="filter-sort-pair"><select class="input-xs" name="sort[]"><option value="" @selected(! isset($filter['sort'][$i]))></option>@foreach (IssueFilter::SORT_LABELS as $key => $label)<option value="{{ $key }}" @selected(($filter['sort'][$i] ?? null) === $key)>{{ __($label) }}</option>@endforeach</select><select class="input-xs" name="dir[]"><option value="" @selected(! isset($filter['dir'][$i]))></option><option value="ASC" @selected(($filter['dir'][$i] ?? null) === 'ASC')>{{ __('Cronologico') }}</option><option value="DESC" @selected(($filter['dir'][$i] ?? null) === 'DESC')>{{ __('Cronologico inverso') }}</option></select></div>@endfor</div></fieldset></div></section></details></div>				</div>
			</div>
			<div class="widget-toolbox padding-8 clearfix">
				<div class="btn-toolbar pull-left">
					<div class="form-inline">
						<input type="text" id="filter-search-txt" class="input-sm" size="16" name="search" placeholder="{{ __('Ricerca') }}" value="{{ $filter['search'] }}" />						<input type="submit" class="btn btn-primary btn-sm no-float" name="filter_submit" value="{{ __('Applica il filtro') }}" />
					</div>
				</div>
			</div>
			</form>
		</div>
		</div>
	</div>
</div>
