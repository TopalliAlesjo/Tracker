{{-- print_column_* di columns_api.php --}}
@php
    use App\Support\Ui\TicketUi;
    use App\Support\Projects\ProjectPermissions;
    $viewer = auth()->user();
    $dueLevel = $ticket->due_date ? TicketUi::dueLevel($ticket) : null;
    $dueSecs = $ticket->due_date ? $ticket->due_date->getTimestamp() - now()->getTimestamp() : 0;
    $overdueTitle = $dueLevel === 'overdue' ? __('In ritardo dal :date', ['date' => TicketUi::date($ticket->due_date)]) : ($dueSecs <= 86400 ? __('Scade tra meno di un giorno') : __('Scade tra :count giorni', ['count' => (int) ceil($dueSecs / 86400)]));
@endphp
@switch($column)
@case('selection')<td class="column-selection"><div class="checkbox no-padding no-margin"><label><input type="checkbox" name="bug_arr[]" value="{{ $ticket->id }}" class="ace" /><span class="lbl"></span></label></div></td>@break
@case('edit')<td class="column-edit">@if (ProjectPermissions::can($viewer, $ticket->project, 'tickets.update') && ! \App\Support\Tickets\TicketService::isReadOnly($viewer, $ticket))<a href="{{ route('tickets.edit', $ticket) }}"><i class="fa fa-pencil bigger-130 padding-2 grey" title="{{ __('Modifica') }}"></i></a>@include('tickets.partials.quick-edit')@else&#160;@endif</td>@break
@case('priority')<td class="column-priority"><span class="priority-cell priority-{{ $ticket->priority }}">{{ TicketUi::priorityIcon($ticket->priority) }}<span class="priority-label">{{ $ticket->priorityLabel() }}</span></span></td>@break
@case('id')<td class="column-id"><a href="{{ route('tickets.show', $ticket) }}">{{ $ticket->displayId() }}</a></td>@break
@case('bugnotes_count')<td class="column-bugnotes-count">@if ($ticket->visible_notes_count > 0)<a href="{{ route('tickets.show', $ticket) }}#bugnotes">{{ $ticket->visible_notes_count }}</a>@else&#160;@endif</td>@break
@case('attachment_count')<td class="column-attachments">@if ($ticket->attachments_count > 0)<a href="{{ route('tickets.show', $ticket) }}#attachments" title="{{ __('Visualizza :attachments_count allegati per l\'anomalia #:id', ['attachments_count' => $ticket->attachments_count, 'id' => $ticket->id]) }}">{{ $ticket->attachments_count }}</a>@else &#160; @endif</td>@break
@case('project_id')<td class="column-project"><span class="project-cell"><i class="fa fa-folder-o" aria-hidden="true"></i> {{ $ticket->project->name }}</span></td>@break
@case('reporter_id')<td class="column-reporter">{{ TicketUi::personChip($ticket->reporter, 'sconosciuto') }}</td>@break
@case('handler_id')<td class="column-assigned-to">{{ TicketUi::personChip($ticket->handler) }}</td>@break
@case('category_id')@php($categoryOrigin = $ticket->category !== null && $ticket->category->project_id !== $ticket->project_id ? \Illuminate\Support\Str::between($ticket->category->fullName($ticket->project_id), '[', ']') : null)<td class="column-category"><div class="align-left">{{ $ticket->category?->name ?? '' }}@if ($categoryOrigin !== null) <span class="cell-origin" title="{{ __('Categoria di «:categoryOrigin»', ['categoryOrigin' => $categoryOrigin]) }}">({{ $categoryOrigin === __('Tutti i progetti') ? 'comune' : $categoryOrigin }})</span>@endif</div></td>@break
@case('severity')<td class="column-severity">{{ TicketUi::severityPill($ticket) }}</td>@break
@case('reproducibility')<td class="column-reproducibility">{{ \App\Support\Fields::labels('reproducibilities')[$ticket->reproducibility] ?? '' }}</td>@break
@case('status')<td class="column-status"><div class="align-left"><span title="{{ \App\Support\Fields::labels('resolutions')[$ticket->resolution] ?? '' }}">{{ TicketUi::statusPill($ticket->status) }}</span></div></td>@break
@case('resolution')<td class="column-resolution">{{ \App\Support\Fields::labels('resolutions')[$ticket->resolution] ?? '' }}</td>@break
@case('view_state')<td class="column-view-state">{{ $ticket->is_private ? __('privato') : __('pubblico') }}</td>@break
@case('version')<td class="column-version">{{ $ticket->version?->name }}</td>@break
@case('fixed_in_version')<td class="column-fixed-in-version">{{ $ticket->fixedInVersion?->name }}</td>@break
@case('target_version')<td class="column-target-version">{{ $ticket->targetVersion?->name }}</td>@break
@case('date_submitted')<td class="column-date-submitted">{{ TicketUi::date($ticket->created_at) }}</td>@break
@case('last_updated')<td class="column-last-modified">@if ($ticket->updated_at->greaterThan(now()->subHours((int) $filter['highlight_changed'])))<span class="bold">{{ TicketUi::date($ticket->updated_at) }}</span>@else{{ TicketUi::date($ticket->updated_at) }}@endif</td>@break
@case('due_date')<td class="column-due-date{{ $dueLevel !== null ? ' due-'.$dueLevel : '' }}">@if ($ticket->due_date){{ TicketUi::date($ticket->due_date) }}@else&#160;@endif</td>@break
@case('overdue')<td class="column-overdue">@if ($ticket->due_date)<i class="fa {{ $dueLevel === 'overdue' ? 'fa-times-circle-o' : ($dueLevel === null ? 'fa-info-circle' : 'fa-warning') }} " title="{{ $overdueTitle }}"></i>@else&#160;@endif</td>@break
@case('tags')<td class="column-tags">{{ $ticket->tags->pluck('name')->implode(', ') }}</td>@break
@case('summary')<td class="column-summary">@if ($ticket->is_sticky)<i class="fa fa-thumb-tack grey" title="{{ __('In primo piano') }}"></i> @endif<a href="{{ route('tickets.show', $ticket) }}">{{ $ticket->summary }}</a>@if ($ticket->is_private) <i class="fa fa-lock" title="{{ __('privato') }}"></i>@endif</td>@break
@case('description')<td class="column-description"><x-formatted :text="$ticket->description" /></td>@break
@case('steps_to_reproduce')<td class="column-steps-to-reproduce"><x-formatted :text="(string) $ticket->steps_to_reproduce" /></td>@break
@case('additional_information')<td class="column-additional-information"><x-formatted :text="(string) $ticket->additional_info" /></td>@break
@case('votes')<td class="column-votes">{{ $ticket->getAttribute('voters_count') ?: '' }}</td>@break
@default
@if (str_starts_with($column, 'custom_'))<td class="column-custom-{{ \Illuminate\Support\Str::slug(substr($column, 7)) }}">{{ \App\Support\CustomFields\CustomFields::cell($viewer, $ticket, $column) }}</td>@endif
@endswitch
