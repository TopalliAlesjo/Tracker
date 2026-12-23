{{-- login_select_proj_page.php: progetto per la nuova anomalia con «Tutti i progetti». --}}
@extends('layouts.app')

@section('content')
<div class="col-md-12 col-xs-12">
<div id="select-project-div" class="form-container">
	<form id="select-project-form" method="get" action="{{ route('tickets.create') }}">
	<div class="widget-box widget-color-blue2">
		<div class="widget-header widget-header-small">
			<h4 class="widget-title lighter">
				<i class="fa fa-puzzle-piece ace-icon" ></i>				{{ __('Seleziona progetto') }}			</h4>
		</div>
	<div class="widget-body">
	<div class="widget-main no-padding">
	<div class="table-responsive">
		<table class="table table-bordered table-condensed table-striped">
			<tr>
				<td class="category">
					{{ __('Seleziona progetto') }}				</td>
				<td>
					<select id="select-project-id" name="project_id" class="input-sm">
						@foreach ($projects as [$project, $depth])<option value="{{ $project->id }}">{!! str_repeat('&nbsp;', 4 * $depth) !!}{{ $project->name }}</option>@endforeach
					</select>
				</td>
			</tr>
			<tr>
				<td class="category">
					{{ __('Imposta come default') }}				</td>
				<td>
					<label>
						<input type="checkbox" class="ace" id="set-default" name="make_default" value="1" />
						<span class="lbl"></span>
					</label>
				</td>
			</tr>
		</table>
		</div>
		</div>
			<div class="widget-toolbox padding-8 clearfix">
				<input type="submit" class="btn btn-primary btn-sm btn-white btn-round" value="{{ __('Seleziona progetto') }}" />
			</div>
		</div>
	</div>
	</form>
</div>
</div>
@endsection
