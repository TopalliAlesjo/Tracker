{{-- print_all_bug_page.php --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-palette="{{ \App\Support\Ui\Appearance::palette() }}">
<head>
    @include('layouts.head')
</head>
<body class="skin-3">
<table class="table table-condensed no-margin"><tr><td class="bold bigger-120">
	<div class="center">
		{{ $heading }}	</div>
</td></tr>
<tr class="noprint"><td>
@php($wordParams = array_filter(['filter' => $temporary, 'export' => implode(',', $selected), 'show_flag' => $selected !== [] ? 1 : null]))
	<a href="{{ route('tickets.export.word', $wordParams + ['type_page' => 'word']) }}"><i class="fa fa-file-word-o ace-icon" title="{{ __('Word 2000') }}"></i></a>
	<a href="{{ route('tickets.export.word', $wordParams + ['type_page' => 'html']) }}" target="_blank"><i class="fa fa-internet-explorer ace-icon" title="{{ __('Word View') }}"></i></a>
</td></tr></table>
<form method="post" action="{{ route('tickets.print', array_filter(['filter' => $temporary])) }}">
@csrf
<table id="buglist" class="table table-striped table-bordered table-condensed no-margin">
<thead>
<tr>
		<td class="bold bigger-110" colspan="{{ count($columns) }}">
		{{ __('Elenco delle anomalie( :total - :total2 )', ['total' => $total === 0 ? 0 : 1, 'total2' => $total]) }}	</td>
</tr>
<tr class="row-category">
	@foreach ($columns as $column)@include('tickets.partials.column-header', ['sortable' => true])@endforeach</tr>
<tr class="spacer"><td colspan="{{ count($columns) }}"></td></tr></thead>
<tbody>
@foreach ($tickets as $ticket)
<tr>
@foreach ($columns as $column)@include('tickets.partials.column-cell', ['showProject' => false, 'printView' => true])@endforeach</tr>
@endforeach
<tr class="spacer"><td colspan="{{ count($columns) }}"></td></tr><tr class="noprint">
		<td colspan="{{ count($columns) }}">
				<input type="hidden" name="show_flag" value="1" />
				<input type="submit" class="btn btn-sm btn-primary btn-white btn-round" value="{{ __('Mostra solo quelle selezionate') }}" />
		</td>
</tr>
</table>
</form>
@include('layouts.scripts')
</body>
</html>
