{{-- print_page_links(): ordine invertito e pull-right, come nel vecchio tracker. --}}
@if ($pages > 1)
@php
    $link = fn (int $n) => $url($n);
    $first = max(1, $page - 5);
    $first = max(1, min($first, $pages - 10));
    $last = min($first + 10, $pages);
@endphp
<ul class="pagination small no-margin"> @if ($page < $pages)<li class="pull-right"> <a href="{{ $link($pages) }}">{{ __('Ultima') }}</a> </li><li class="pull-right"> <a href="{{ $link($page + 1) }}" data-shortcut="next-page">{{ __('Successiva') }}</a> </li>@else<li class="disabled pull-right"><a>{{ __('Ultima') }}</a></li><li class="disabled pull-right"><a>{{ __('Successiva') }}</a></li>@endif
@if ($last < $pages)<li class="pull-right"><a> ... </a></li>@endif
@for ($i = $last; $i >= $first; $i--)@if ($i === $page)<li class="active pull-right"><a>{{ $i }}</a></li>@else<li class="pull-right"><a href="{{ $link($i) }}">{{ $i }}</a></li>@endif&#160;@endfor
@if ($first > 1)<li class="pull-right"><a> ... </a></li>@endif
@if ($page > 1)<li class="pull-right"> <a href="{{ $link($page - 1) }}" data-shortcut="prev-page">{{ __('Precedente') }}</a> </li><li class="pull-right"> <a href="{{ $link(1) }}">{{ __('Prima pagina') }}</a> </li>@else<li class="disabled pull-right"><a>{{ __('Precedente') }}</a></li><li class="disabled pull-right"><a>{{ __('Prima pagina') }}</a></li>@endif
 </ul>
@endif
