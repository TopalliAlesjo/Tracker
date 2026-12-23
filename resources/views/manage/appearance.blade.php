{{-- manage_config_appearance_page.php --}}
@extends('layouts.app')

@section('content')
<x-admin.page active="appearance" :title="__('Aspetto')" :description="__('Scegli i colori di :config: valgono per tutti gli utenti e tutti i progetti, con il tema chiaro e con quello scuro.', ['config' => config('app.name')])">
@if ($saved)
	<div class="alert alert-success" role="status">{{ __('Colori salvati: ora li vedono tutti.') }}</div>
@endif
	<form method="post" action="{{ route('manage.appearance.update') }}" id="appearance-form" class="adm-card">
		@csrf
		<div class="adm-card-body">
			<fieldset class="sys-fieldset" aria-describedby="palette-help">
				<legend>{{ __('Palette di colori') }}</legend>
				<p id="palette-help" class="adm-hint">{{ __('Scegli una palette per provarla subito su questa pagina. I colori degli stati non cambiano: si modificano in «Stati e workflow».') }}</p>
				<div class="palette-options">
@foreach (\App\Support\Ui\Appearance::PALETTE_LABELS as $preset => $label)
					<label class="palette-option" data-palette="{{ $preset }}">
						<input type="radio" name="palette" value="{{ $preset }}" @checked($palette === $preset) required>
						<span class="palette-swatch" aria-hidden="true"><span></span><span></span><span></span></span>
						<span>{{ __($label) }}</span>
@if ($palette === $preset)
						<span class="adm-badge">{{ __('In uso') }}</span>
@endif
					</label>
@endforeach
				</div>
			</fieldset>
		</div>
		<div class="adm-card-foot">
			<button type="submit" class="btn btn-primary">{{ __('Salva per tutti') }}</button>
			<span class="adm-hint">{{ __('Finché non salvi, l\'anteprima la vedi solo tu.') }}</span>
		</div>
	</form>
</x-admin.page>
@endsection
