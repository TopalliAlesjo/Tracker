{!! implode("\n\n", $textLines) !!}
@isset($actionUrl)

{!! $actionText !!}: {!! $actionUrl !!}
@endisset

--
{!! config('app.name') !!} · {!! url('/') !!}
