{{-- view_all_bug_page.php + view_all_inc.php --}}
@extends('layouts.app')

@php
    use App\Support\Tickets\BulkActions;
    $viewer = auth()->user();
    $showProject = \App\Support\Ui\CurrentProject::id($viewer) === null || $list->tickets->pluck('project_id')->unique()->count() > 1;
    // Con più progetti nell'elenco il progetto ha una colonna sua, subito prima della categoria.
    if ($showProject && ! in_array('project_id', $columns, true)) {
        $at = array_search('category_id', $columns, true);
        $at = $at === false ? (int) array_search('summary', $columns, true) + 1 : $at;
        array_splice($columns, $at, 0, ['project_id']);
    }
    $actions = BulkActions::available($viewer);
    $pageUrl = fn (int $n) => route('tickets.index', array_filter(['filter' => $temporary, 'page_number' => $n]));
@endphp

@section('content')
@include('tickets.partials.filter-box')
<div class="col-md-12 col-xs-12">
	<div class="space-10"></div>
	<form id="bug_action" method="post" action="{{ route('tickets.bulk') }}">
		@csrf
		<div class="widget-box widget-color-blue2">
			<div class="widget-header widget-header-small">
				<h4 class="widget-title lighter">
<i class="fa fa-columns ace-icon" ></i>{{ __('Elenco delle anomalie') }}<span class="badge"> {{ $list->first() }} - {{ $list->last() }} / {{ $list->total }}</span>				</h4>
			</div>
			<div class="widget-body">
				<div class="widget-toolbox padding-8 clearfix">
					<div class="btn-toolbar">
						<div class="btn-group pull-left">
@if ($canPrint)<a class="btn btn-primary btn-white btn-round btn-sm" href="{{ route('tickets.print', array_filter(['filter' => $temporary])) }}">{{ __('Stampa il report') }}</a>@endif<a class="btn btn-primary btn-white btn-round btn-sm" href="{{ route('tickets.export.csv', array_filter(['filter' => $temporary])) }}">{{ __('Esporta in CSV') }}</a><a class="btn btn-primary btn-white btn-round btn-sm" href="{{ route('tickets.export.excel', array_filter(['filter' => $temporary])) }}">{{ __('Esporta in Excel') }}</a>@if ($canSummary)<a class="btn btn-primary btn-white btn-round btn-sm" href="{{ route('summary', array_filter(['filter' => $temporary ?? \App\Http\Controllers\TicketListController::encode($filter)])) }}">{{ __('Sommario') }}</a>@endif						</div>
						<div class="btn-group pull-right">@include('partials.pagination', ['page' => $list->page, 'pages' => $list->pages, 'url' => $pageUrl])</div>
					</div>
				</div>
			</div>
			<div class="widget-main no-padding">
				<div class="table-responsive checkbox-range-selection">
					<table id="buglist" class="table table-bordered table-condensed table-hover table-striped" x-data="ticketList" x-on:keydown.window="onKey($event)">
						<thead>
							<tr class="buglist-headers">
@foreach ($columns as $column)@if ($column !== 'selection' || $actions !== [])@include('tickets.partials.column-header', ['sortable' => true])@endif @endforeach
							</tr>
						</thead>
						<tbody>
@php($stickyDone = false)
@foreach ($list->tickets as $ticket)
@if (! $stickyDone && ! $ticket->is_sticky && $loop->index > 0 && $list->tickets[$loop->index - 1]->is_sticky)
@php($stickyDone = true)
<tr><td class="left" colspan="{{ count($columns) }}" bgcolor="#999999">&#160;</td></tr>
@endif
<tr id="ticket-{{ $ticket->id }}" data-ticket-row data-url="{{ route('tickets.show', $ticket) }}" tabindex="-1">@foreach ($columns as $column)@if ($column !== 'selection' || $actions !== [])@include('tickets.partials.column-cell')@endif @endforeach</tr>
@endforeach
						</tbody>
					</table>
				</div>
				<div class="widget-toolbox padding-8 clearfix">
					@if ($actions !== [] && in_array('selection', $columns, true))
					<div class="form-inline pull-left">
<label class="inline"><input class="ace check_all input-sm" type="checkbox" id="bug_arr_all" name="bug_arr_all" value="all" /><span class="lbl padding-6">{{ __('Seleziona tutte') }} </span > </label>
			<select name="action" class="input-sm" data-ui-search="false">
				@foreach ($actions as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
			</select>
			<input type="submit" class="btn btn-primary btn-white btn-sm btn-round" value="{{ __('OK') }}"/>
					</div>
					@endif
					<div class="btn-group pull-right">
						@include('partials.pagination', ['page' => $list->page, 'pages' => $list->pages, 'url' => $pageUrl])
					</div>
				</div>
			</div>
		</div>
	</form>
</div>
@endsection
