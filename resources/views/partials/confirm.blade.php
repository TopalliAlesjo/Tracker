{{-- helper_ensure_confirmed(): pagina di conferma prima di un'eliminazione. --}}
@extends('layouts.app')

@section('content')
<div class="col-md-12 col-xs-12">
<div class="space-10"></div>
<div class="alert alert-warning center">
<p class="bigger-110">
{{ $message }}
</p>
<div class="space-10"></div>
<form method="post" class="center" action="{{ $action }}">
@csrf
@method($method ?? 'POST')
<input type="submit" class="btn btn-primary btn-white btn-round" value="{{ $button }}" />
</form>
<div class="space-10"></div>
</div>
</div>
@endsection
