{{-- Interruttore con spiegazione. Gli attributi (wire:model, wire:click, id, disabled…) vanno sulla casella. --}}
@props(['label', 'hint' => null, 'checked' => null, 'compact' => false])
<label @class(['adm-switch', 'is-compact' => $compact])>
	<input type="checkbox" role="switch" {{ $attributes }} @checked($checked === true) @if ($compact) aria-label="{{ $label }}" @endif>
	<span class="adm-switch-track" aria-hidden="true"></span>
@unless ($compact)
	<span class="adm-switch-text"><strong>{{ $label }}</strong>@if ($hint)<small>{{ $hint }}</small>@endif</span>
@endunless
</label>
