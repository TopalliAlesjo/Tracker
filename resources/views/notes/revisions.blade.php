{{-- bug_revision_view_page.php per una nota (senza JavaScript o aperta in una nuova scheda). --}}
@extends('layouts.app')

@section('content')
<div class="col-md-12 col-xs-12">
<div class="widget-box widget-color-blue2">
	<div class="widget-header widget-header-small">
		<h4 class="widget-title lighter"><i class="fa fa-history ace-icon"></i> {{ $title }}</h4>
	</div>
	<div class="widget-body">
		<div class="widget-main">
			@include('notes.partials.revisions')
		</div>
		<div class="widget-toolbox padding-8 clearfix">
			<a class="btn btn-primary btn-white btn-round" href="{{ route('tickets.show', $note->ticket_id) }}#c{{ $note->id }}">{{ __('Torna all\'anomalia') }}</a>
		</div>
	</div>
</div>
</div>
@endsection
