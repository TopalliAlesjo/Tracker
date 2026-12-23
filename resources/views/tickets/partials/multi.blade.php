{{-- Tendina a scelta multipla del filtro, come quelle di filter_form_api.php. --}}
<select class="input-xs"  multiple="multiple" size="10" name="{{ $name }}[]">
@foreach ($options as $value => $label)
<option value="{{ $value }}" @selected(in_array((string) $value, array_map('strval', $selected), true))>{{ $label }}</option>
@endforeach
</select>
