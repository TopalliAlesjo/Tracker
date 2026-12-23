@props(['text' => '', 'inline' => false])
{{-- Testo scritto dagli utenti, formattato come nel vecchio tracker (Markdown, #ticket, @utente). --}}
@if ($inline)
    <span {{ $attributes->class('formatted formatted-inline') }}>{{ app(\App\Support\Formatting\TextFormatter::class)->inline($text) }}</span>
@else
    <div {{ $attributes->class('formatted') }}>{{ app(\App\Support\Formatting\TextFormatter::class)->toHtml($text) }}</div>
@endif
