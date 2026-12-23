@php($detail = \App\Support\Ui\ErrorPages::detail($exception ?? null))
@include('errors.layout', ['code' => 403, 'title' => __('Accesso negato'), 'text' => $detail ?? __('Non hai i permessi per questa pagina o per questa operazione.')])
