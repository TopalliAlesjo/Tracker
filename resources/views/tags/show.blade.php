{{-- tag_view_page.php --}}
@extends('layouts.app')

@section('content')
<div class="col-md-12 col-xs-12">
<div class="space-10"></div>
<div class="widget-box widget-color-blue2">
<div class="widget-header widget-header-small">
<h4 class="widget-title lighter">
	<i class="fa fa-tag ace-icon" ></i>	{{ __('Dettagli etichetta: :tag', ['tag' => $tag->name]) }}</h4>
</div>
<div class="widget-body">
<div class="widget-toolbox padding-8 clearfix">
	<a class="btn btn-primary btn-white btn-round btn-sm" href="{{ route('tickets.index', ['temporary' => 'y', 'tag_string' => $tag->name, 'status' => [0], 'project_id' => [0]]) }}">{{ __('Anomalie collegate (:count)', ['count' => $count]) }}</a>
</div>
<div class="widget-main no-padding">
<div class="table-responsive">
<table class="table table-bordered table-condensed table-striped">
	<tr>
		<td class="category">{{ __('ID etichetta') }}</td>
		<td>{{ $tag->id }}</td>
	</tr>
	<tr>
		<td class="category">{{ __('Nome') }}</td>
		<td>{{ $tag->name }}</td>
	</tr>
	<tr>
		<td class="category">{{ __('Descrizione') }}</td>
		<td>{{ $tag->description }}</td>
	</tr>
	<tr>
		<td class="category">{{ __('Proprietario') }}</td>
		<td>{{ \App\Support\Ui\TicketUi::userLink($tag->user) }}</td>
	</tr>
	<tr>
		<td class="category">{{ __('Data inserimento') }}</td>
		<td>{{ \App\Support\Ui\TicketUi::dateTime($tag->created_at) }}</td>
	</tr>
	<tr>
		<td class="category">{{ __('Ultima modifica') }}</td>
		<td>{{ \App\Support\Ui\TicketUi::dateTime($tag->updated_at) }}</td>
	</tr>
@if ($related->isNotEmpty())
	<tr>
		<td class="category">{{ __('Etichette correlate') }}</td>
		<td>
@foreach ($related as $other)
			<a class="btn btn-xs btn-primary btn-white btn-round" href="{{ route('tags.show', $other) }}" title="{{ $other->description }}">{{ $other->name }}</a> <span class="badge">{{ $other->tickets_count }}</span>&#160;
@endforeach
		</td>
	</tr>
@endif
</table>
</div>
</div>
</div>
</div>
</div>
@endsection
