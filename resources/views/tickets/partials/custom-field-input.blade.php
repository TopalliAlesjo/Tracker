{{-- print_custom_field_input(): campo personalizzato nei moduli. $field, $value (valore salvato o null). --}}
@php
    use App\Support\CustomFields\CustomFields;
    $name = CustomFields::inputName($field);
    $old = old($name);
    $current = $old !== null ? $old : $value;
    $chosen = is_array($current) ? $current : CustomFields::selected(is_string($current) ? $current : null);
    $text = is_array($current) ? '' : (string) $current;
    // Un valore non più ammesso resta visibile: altrimenti salvando sparirebbe, o diventerebbe la prima voce, senza che nessuno lo sappia.
    $options = $field->options();
    $staleChoices = array_values(array_filter($chosen, fn ($v) => is_string($v) && $v !== '' && ! in_array($v, $options, true)));
    $stale = $text !== '' && match ($field->type) {
        'enum', 'list', 'radio' => ! in_array($text, $options, true),
        'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) !== 1,
        'numeric' => preg_match('/^-?\d+$/', $text) !== 1,
        default => false,
    };
    $maxlength = $field->length_max > 0 ? $field->length_max : null;
@endphp
@switch($field->type)
@case('textarea')<textarea class="form-control" id="{{ $name }}" name="{{ $name }}" cols="70" rows="8" @if ($maxlength) maxlength="{{ $maxlength }}" @endif @required(CustomFields::required($field, $context))>{{ $text }}</textarea>@break
@case('enum')<select id="{{ $name }}" name="{{ $name }}" class="input-sm" @required(CustomFields::required($field, $context))>@if (! CustomFields::required($field, $context) || $text === '')<option value=""></option>@endif @if ($stale)<option value="{{ $text }}" selected>{{ __(':text (non più previsto)', ['text' => $text]) }}</option>@endif @foreach ($options as $option)<option value="{{ $option }}" @selected($text === $option)>{{ $option }}</option>@endforeach</select>@break
@case('list')<select id="{{ $name }}" name="{{ $name }}" class="input-sm" size="{{ min(5, max(2, count($options))) }}" @required(CustomFields::required($field, $context))>@if ($stale)<option value="{{ $text }}" selected>{{ __(':text (non più previsto)', ['text' => $text]) }}</option>@endif @foreach ($options as $option)<option value="{{ $option }}" @selected($text === $option)>{{ $option }}</option>@endforeach</select>@break
@case('multilist')<input type="hidden" name="{{ $name }}[]" value="" /><select id="{{ $name }}" name="{{ $name }}[]" class="input-sm" multiple size="{{ min(5, max(2, count($options))) }}">@foreach ($staleChoices as $option)<option value="{{ $option }}" selected>{{ __(':option (non più previsto)', ['option' => $option]) }}</option>@endforeach @foreach ($options as $option)<option value="{{ $option }}" @selected(in_array($option, $chosen, true))>{{ $option }}</option>@endforeach</select>@break
@case('checkbox')<input type="hidden" name="{{ $name }}[]" value="" />@foreach ($staleChoices as $option)<label><input type="checkbox" class="ace" name="{{ $name }}[]" value="{{ $option }}" checked /><span class="lbl padding-6">{{ __(':option (non più previsto)', ['option' => $option]) }}</span></label>&#160;&#160;@endforeach @foreach ($options as $option)<label><input type="checkbox" class="ace" name="{{ $name }}[]" value="{{ $option }}" @checked(in_array($option, $chosen, true)) /><span class="lbl padding-6">{{ $option }}</span></label>&#160;&#160;@endforeach @break
@case('radio')@unless (CustomFields::required($field, $context))<label><input type="radio" class="ace" name="{{ $name }}" value="" @checked($text === '') /><span class="lbl padding-6">{{ __('(nessuno)') }}</span></label>&#160;&#160;@endunless @if ($stale)<label><input type="radio" class="ace" name="{{ $name }}" value="{{ $text }}" checked /><span class="lbl padding-6">{{ __(':text (non più previsto)', ['text' => $text]) }}</span></label>&#160;&#160;@endif @foreach ($options as $option)<label><input type="radio" class="ace" name="{{ $name }}" value="{{ $option }}" @checked($text === $option) /><span class="lbl padding-6">{{ $option }}</span></label>&#160;&#160;@endforeach @break
@case('date')<input type="{{ $stale ? 'text' : 'date' }}" id="{{ $name }}" name="{{ $name }}" class="input-sm" value="{{ $text }}" @required(CustomFields::required($field, $context)) />@break
@case('numeric')<input type="{{ $stale ? 'text' : 'number' }}" step="1" id="{{ $name }}" name="{{ $name }}" class="input-sm" value="{{ $text }}" @required(CustomFields::required($field, $context)) />@break
@case('email')<input type="email" id="{{ $name }}" name="{{ $name }}" class="input-sm" size="50" value="{{ $text }}" @if ($maxlength) maxlength="{{ $maxlength }}" @endif @required(CustomFields::required($field, $context)) />@break
@default<input type="text" id="{{ $name }}" name="{{ $name }}" class="input-sm" size="80" value="{{ $text }}" @if ($maxlength) maxlength="{{ $maxlength }}" @endif @required(CustomFields::required($field, $context)) />
@endswitch
@error($name)<span class="field-error">{{ $message }}</span>@enderror
