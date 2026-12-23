{{-- permalink_page.php --}}
@extends('layouts.app')

@section('content')
<div class="col-md-12 col-xs-12">
	<div class="space-10"></div>
	<p class="lead">
		{{ __('Quello che segue è un link permanente alla configurazione attuale dei filtri:') }}	</p>
	<p>
		<a href="{{ $url }}">{{ $url }}</a>	</p>
	<div class="space-10"></div>
</div>
@endsection
