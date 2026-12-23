@php($detail = \App\Support\Ui\ErrorPages::detail($exception ?? null))
@include('errors.layout', ['code' => 404, 'title' => __('Pagina non trovata'), 'text' => $detail ?? __('La pagina o l\'anomalia che cerchi non esiste, oppure non hai accesso al progetto.')])
