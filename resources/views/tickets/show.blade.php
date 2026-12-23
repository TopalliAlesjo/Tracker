{{-- view.php: bug_view_inc.php + relazioni, osservatori, attività, nota, cronologia. --}}
@extends('layouts.app')

@section('content')
@include('tickets.partials.details')
@include('tickets.partials.relations')
@include('tickets.partials.monitors')
@include('tickets.partials.activities')
@include('tickets.partials.time-tracking')
@include('tickets.partials.note-form')
@include('tickets.partials.history')
@endsection
