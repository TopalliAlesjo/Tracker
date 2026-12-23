{{-- Paginazione dei pannelli Livewire, con i pulsanti del vecchio tracker. --}}
@if ($paginator->hasPages())
    @php($page = $paginator->getPageName())
    <nav class="btn-group pull-right" aria-label="{{ __('Pagine') }}">
        <span class="padding-right-8">{{ __('Pagina :currentPage di :lastPage', ['currentPage' => $paginator->currentPage(), 'lastPage' => $paginator->lastPage()]) }}</span>
        <button type="button" class="btn btn-primary btn-xs btn-white btn-round" wire:click="previousPage('{{ $page }}')" @disabled($paginator->onFirstPage()) data-shortcut="prev-page">{{ __('Precedente') }}</button>
        <button type="button" class="btn btn-primary btn-xs btn-white btn-round" wire:click="nextPage('{{ $page }}')" @disabled(! $paginator->hasMorePages()) data-shortcut="next-page">{{ __('Successiva') }}</button>
    </nav>
@endif
