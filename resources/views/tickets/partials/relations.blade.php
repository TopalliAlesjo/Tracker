{{-- bug_view_relationship_view_box() --}}
@if ($flags['relations'] || $relations !== [])
@php($collapsedRel = str_contains((string) ($_COOKIE['TRACKER_COLLAPSE_SETTINGS'] ?? ''), 'relationships:1'))
	<div class="col-md-12 col-xs-12">
	<div class="space-10"></div>
	<div id="relationships" class="widget-box widget-color-blue2 {{ $collapsedRel ? 'collapsed' : '' }}">
	<div class="widget-header widget-header-small">
		<h4 class="widget-title lighter">
			<i class="fa fa-sitemap ace-icon" ></i>			{{ __('Relazioni') }}		</h4>
		<div class="widget-toolbar">
			<a data-action="collapse" href="#">
				<i class="fa {{ $collapsedRel ? 'fa-chevron-down' : 'fa-chevron-up' }} 1 ace-icon bigger-125" ></i>			</a>
		</div>
	</div>
	<div class="widget-body">
@if ($flags['relations'])
		<div class="widget-toolbox padding-8 clearfix">
		<div class="btn-group pull-right noprint">
		</div>
		<form method="post" action="{{ route('relations.store', $ticket) }}" class="form-inline noprint">
			@csrf
			<label class="inline">{{ __('Questa anomalia è') }}&#160;&#160;</label>
			<select class="input-sm relationship-type" name="rel_type" data-ui-search="false">
<option value="2">{{ __('madre di') }}</option>
<option value="3">{{ __('figlia di') }}</option>
<option value="0">{{ __('duplicato di') }}</option>
<option value="4">{{ __('duplicata da') }}</option>
<option value="1" selected="selected">{{ __('in relazione con') }}</option>
</select>
			<input type="text" class="input-sm" name="dest_bug_id" value="" aria-label="{{ __('Numero anomalia') }}" />
			<input type="submit" class="btn btn-primary btn-sm btn-white btn-round"
				   name="add_relationship" value="{{ __('Aggiungi') }}" />
		</form>
		</div>
@endif
		<div class="widget-main no-padding">
			<div class="table-responsive">
@if ($relations !== [])
<table class="table table-bordered table-condensed table-hover">
@foreach ($relations as [$description, $other, $relation])
<tr><td>{{ str_replace(' ', "\u{00A0}", $description) }}&#160;</td><td><a href="{{ route('tickets.show', $other) }}">{{ $other->displayId() }}</a></td><td><i class="fa fa-square fa-status-box status-{{ $other->status_id }}-fg" ></i> <span class="issue-status" title="{{ \App\Support\Fields::labels('resolutions')[$other->resolution] ?? '' }}">{{ $other->status->label() }}</span></td><td>{{ $other->handler ? str_replace(' ', "\u{00A0}", $other->handler->name ?: $other->handler->username) : '' }}&#160;</td><td><span class="padding-right-4"><x-formatted inline :text="$other->summary" /></span>@if ($other->is_private)<i class="fa fa-lock ace-icon" title="{{ __('privato') }}"></i>@endif @if ($flags['relations']) <form method="post" action="{{ route('relations.destroy', [$ticket, $relation]) }}" class="inline" data-confirm="{{ __('Eliminare questa relazione?') }}">@csrf @method('DELETE')<button type="submit" class="btn-link red noprint zoom-130"><i class="fa fa-trash-o ace-icon bigger-115" ></i></button></form>@endif&#160;</td></tr>
@endforeach
@if ($relations !== [] && collect($relations)->contains(fn ($r) => $r[2]->type === 'parent_of' && $r[2]->source_id === $ticket->id && $r[1]->status->type === \App\Enums\StatusType::Open))
<tr><td colspan="5"><strong>{{ __('Non tutte le anomalie figlie di questa anomalia risultano risolte oppure chiuse.') }}</strong></td></tr>
@endif
</table>
@endif
			</div>
		</div>
	</div>
	</div>
	</div>
@endif
