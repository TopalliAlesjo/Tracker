{{-- Gestisci → Stato del sistema. --}}
@extends('layouts.app')

@php($badges = ['ok' => ['is-ok', 'fa-check', __('A posto')], 'warning' => ['is-warn', 'fa-exclamation-triangle', __('Attenzione')], 'error' => ['is-bad', 'fa-times', __('Problema')]])
@section('content')
<x-admin.page active="system" :title="__('Stato del sistema')" :description="__('Controlla che tutto ciò che lavora dietro le quinte funzioni: database, email, attività programmate, file.')">
	<x-slot:actions><a class="btn btn-white" href="{{ route('admin.system') }}"><i class="fa fa-refresh" aria-hidden="true"></i>{{ __('Ricontrolla') }}</a></x-slot:actions>

@if ($problems === [])
	<div class="sys-ok" role="status"><i class="fa fa-check-circle" aria-hidden="true"></i><div><strong>{{ __('Tutto funziona') }}</strong><span>{{ __('Nessun controllo segnala problemi.') }}</span></div></div>
@else
	<x-admin.card class="sys-problems" :title="count($problems) === 1 ? __('C\'è una cosa da sistemare') : __('Ci sono :count cose da sistemare', ['count' => count($problems)])" icon="fa-exclamation-triangle" flush>
		<ul class="sys-rows">
@foreach ($problems as $check)
			<li id="{{ $check['key'] }}">
				<span class="adm-badge {{ $badges[$check['state']][0] }}"><i class="fa {{ $badges[$check['state']][1] }}" aria-hidden="true"></i> {{ $badges[$check['state']][2] }}</span>
				<div class="sys-row-text">
					<strong>{{ $check['label'] }}</strong>
					<span>{{ $check['detail'] }}</span>
@if ($check['fix'])
					<div class="sys-fix"><strong>{{ __('Come risolvere') }}</strong><span>{{ $check['fix'] }}</span>
@if ($check['command'])
						<div class="sys-command"><code id="cmd-{{ $check['key'] }}">{{ $check['command'] }}</code><button type="button" class="btn btn-white btn-sm" data-copy="#cmd-{{ $check['key'] }}"><i class="fa fa-clipboard" aria-hidden="true"></i>{{ __('Copia') }}</button></div>
@endif
					</div>
@endif
				</div>
			</li>
@endforeach
		</ul>
	</x-admin.card>
@endif

@if ($import !== null)
	<x-admin.card :title="__('Import dal vecchio tracker')" icon="fa-download" :description="__('Eseguito durante l\'installazione.')">
		@include('livewire.install.import-report')
	</x-admin.card>
@endif

	<div class="sys-checks">
@foreach ($groups as $group => $checks)
		<x-admin.card :title="__($group)" flush>
			<ul class="sys-rows">
@foreach ($checks as $check)
				<li>
					<div class="sys-row-text"><strong>{{ $check['label'] }}</strong><span>{{ $check['detail'] }}</span></div>
					<span class="adm-badge {{ $badges[$check['state']][0] }}"><i class="fa {{ $badges[$check['state']][1] }}" aria-hidden="true"></i> {{ $badges[$check['state']][2] }}</span>
				</li>
@endforeach
			</ul>
		</x-admin.card>
@endforeach
	</div>
</x-admin.page>
@endsection
