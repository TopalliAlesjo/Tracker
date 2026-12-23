{{-- Campo di un modulo: etichetta sopra, controllo, aiuto, errore. error = chiave dell'errore di validazione. --}}
@props(['label', 'for' => null, 'hint' => null, 'required' => false, 'error' => null, 'wide' => false])
<div {{ $attributes->class(['adm-field', 'is-wide' => $wide, 'has-error' => $error !== null && $errors->has($error)]) }}>
@if ($for)
	<label for="{{ $for }}">{{ $label }}@if ($required) <span class="required" title="{{ __('obbligatorio') }}">*</span>@endif</label>
@else
	<span class="adm-field-label">{{ $label }}@if ($required) <span class="required" title="{{ __('obbligatorio') }}">*</span>@endif</span>
@endif
	{{ $slot }}
@if ($hint)
	<p class="adm-hint">{{ $hint }}</p>
@endif
@if ($error !== null && $errors->has($error))
	<span class="field-error" role="alert">{{ $errors->first($error) }}</span>
@endif
</div>
