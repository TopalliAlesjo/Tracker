{{-- account_manage_columns_page.php (manage_columns_inc.php) --}}
@extends('layouts.app')

@section('content')
@include('account.tabs', ['active' => 'columns'])
<div class="col-md-12 col-xs-12">
<div class="space-10"></div>
<div class="widget-box widget-color-blue2">
<div class="widget-header widget-header-small">
	<h4 class="widget-title lighter">
		<i class="fa fa-columns ace-icon" ></i>		{{ __('Gestisci colonne') }}	</h4>
</div>
<div id="manage-columns-div" class="form-container">
	<form id="manage-columns-form" method="post" action="{{ route('account.columns.update') }}">
<div class="widget-body">
<div class="widget-main no-padding">
	<div class="table-responsive">
		<table class="table table-bordered table-condensed table-striped">
		<fieldset>
			@csrf
			<tr>
				<td class="category">
					{{ __('Tutte le colonne disponibili') }}				</td>
				<td>
										<textarea class="form-control"  id="all-columns" tabindex="1" name="all_columns" readonly="readonly" cols="80" rows="5">
{{ implode(', ', $all) }}</textarea>
				</td>
			</tr>
@foreach ($targets as $key => [$label, $field, $columns])
			<tr>
				<td class="category">
					{{ $label }}				</td>
				<td>
										<textarea class="form-control" id="{{ str_replace('_', '-', $field) }}" tabindex="{{ $loop->iteration + 1 }}" name="{{ $field }}" cols="80" rows="5">
{{ old($field, implode(', ', $columns)) }}</textarea>
				</td>
			</tr>
@endforeach
		</fieldset>
		</table>
	</div>
	</div>
	<div class="widget-toolbox padding-8 clearfix">
		<span class="required pull-right"> {{ __('* obbligatorio') }}</span>
					<input tabindex="6" type="submit" class="btn btn-primary btn-sm btn-white btn-round" name="update_columns" value="{{ __('Aggiorna colonne') }}" /> </div>
	</div>
	</div>
	</form>
</div>
<div class="space-10"></div>
<div class="form-container">
	<form method="post" action="{{ route('account.columns.update') }}">
		<fieldset>
			@csrf
			<input type="hidden" name="reset" value="1" />
			<input type="submit" class="btn btn-primary btn-white btn-round" value="{{ __('Ripristina configurazione colonne') }}" />
		</fieldset>
	</form>
</div>
</div>
@endsection
