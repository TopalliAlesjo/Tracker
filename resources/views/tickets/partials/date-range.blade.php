{{-- Intervallo di date del filtro (print_filter_do_filter_by_date). --}}
@php
    $startDate = \Illuminate\Support\Carbon::parse($filter[$startField] ?? \App\Support\LocalTime::now()->startOfMonth()->toDateString());
    $endDate = \Illuminate\Support\Carbon::parse($filter[$endField] ?? \App\Support\LocalTime::now()->toDateString());
    $months = [__('Gennaio'), __('Febbraio'), __('Marzo'), __('Aprile'), __('Maggio'), __('Giugno'), __('Luglio'), __('Agosto'), __('Settembre'), __('Ottobre'), __('Novembre'), __('Dicembre')];
    $years = range(\App\Support\LocalTime::now()->year, 2000);
@endphp
<table>
		<tr>
			<td colspan="2">
				<input type="hidden" name="{{ $flag }}" value="0" />
				<label>
					<input class="input-xs ace js_switch_date_inputs_trigger" type="checkbox" id="{{ $id }}"
						name="{{ $flag }}" value="on"
						@checked($filter[$flag]) />
					<span class="lbl padding-6 small">{{ $label }}</span>
				</label>
			</td>
		</tr>
@foreach (['start' => [$startDate, __('Data di inizio:')], 'end' => [$endDate, __('Data di fine:')]] as $part => [$date, $caption])
		<tr>
			<td>
			{{ $caption }}			</td>
			<td class="nowrap">
			<select class="input-xs" name="{{ $prefix }}{{ $part }}_year" @disabled(! $filter[$flag])>@foreach ($years as $y)<option value="{{ $y }}" @selected($date->year === $y)>{{ $y }}</option>@endforeach</select>
<select class="input-xs" name="{{ $prefix }}{{ $part }}_month" @disabled(! $filter[$flag])>@foreach ($months as $i => $m)<option value="{{ $i + 1 }}" @selected($date->month === $i + 1)>{{ $m }}</option>@endforeach</select>
<select class="input-xs" name="{{ $prefix }}{{ $part }}_day" @disabled(! $filter[$flag])>@for ($d = 1; $d <= 31; $d++)<option value="{{ $d }}" @selected($date->day === $d)>{{ $d }}</option>@endfor</select>
			</td>
		</tr>
@endforeach
		</table>
