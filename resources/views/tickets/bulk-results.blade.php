{{-- bug_actiongroup.php: elenco delle anomalie su cui l'azione non è riuscita. --}}
@extends('layouts.app')

@section('content')
<div class="col-md-12 col-xs-12">
<div class="alert alert-danger"><p>{{ __('Non è stato possibile aggiornare le seguenti anomalie:') }}</p></div>
<div><br />
<div class="table-responsive">
<table class="table table-bordered table-condensed table-striped">
@foreach ($failed as $id => [$ticket, $reason])
<tr>
	<td width="50%"><a href="{{ route('tickets.show', $ticket) }}">{{ $ticket->displayId() }}</a>: {{ $ticket->summary }}</td>
	<td>{{ $reason }}</td>
</tr>
@endforeach
</table>
</div>
<div class="space-10"></div>
<a class="btn btn-primary btn-white btn-round" href="{{ route('tickets.index') }}">{{ __('Continua') }}</a>
</div>
</div>
@endsection
