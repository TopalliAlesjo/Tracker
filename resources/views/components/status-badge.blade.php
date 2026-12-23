@props(['status'])
<span {{ $attributes->class('badge') }} style="background: {{ $status->color }}; color: {{ $status->textColor() }};">{{ $status->label() }}</span>
