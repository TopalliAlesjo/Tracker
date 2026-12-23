{{-- print_column_title_* di columns_api.php --}}
@php
    [$label, $sortKey] = \App\Support\Tickets\Columns::all()[$column];
    $sortIndex = $sortKey !== null ? array_search($sortKey, $filter['sort'], true) : false;
    $sortLink = fn (string $text) => $sortKey === null || ! $sortable
        ? e($text)
        : '<a href="'.e(route('tickets.index', array_filter(['sort_add' => $sortKey, 'temporary' => $temporary ? 1 : null, 'filter' => $temporary]))).'">'.e($text).'</a>'
            .($sortIndex === 0 ? '&#160;<i class="fa '.($filter['dir'][0] === 'ASC' ? 'fa-caret-up' : 'fa-caret-down').' fa-lg blue" ></i>' : '');
@endphp
@switch($column)
@case('selection')<th class="column-selection"> &#160; </th>@break
@case('edit')<th class="column-edit"> &#160; </th>@break
@case('bugnotes_count')<th class="column-bugnotes-count" title="{{ __('Numero di note') }}"><i class="fa fa-comments-o" aria-hidden="true"></i> {{ __('Note') }}</th>@break
@case('attachment_count')<th class="column-attachments" title="{{ __('Numero di allegati') }}"><i class="fa fa-paperclip" aria-hidden="true"></i> {{ __('Allegati') }}</th>@break
@case('overdue')<th class="column-overdue">{!! $sortLink('') !!}<i class="fa fa-clock-o" title="{{ __('In ritardo') }}"></i></th>@break
@default<th class="column-{{ str_replace('_', '-', $column === 'last_updated' ? 'last_modified' : ($column === 'category_id' ? 'category' : ($column === 'reporter_id' ? 'reporter' : ($column === 'handler_id' ? 'assigned-to' : ($column === 'project_id' ? 'project' : $column))))) }}">{!! $sortLink($label) !!}</th>
@endswitch
