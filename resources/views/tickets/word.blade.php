{{-- print_all_bug_page_word.php: una scheda per anomalia, leggibile da Word. Stili in linea, nessuna risorsa esterna. --}}
@php
    use App\Support\CustomFields\CustomFields;
    use App\Support\Ui\TicketUi;
    $name = fn ($u) => $u === null ? '' : ($u->name !== '' ? $u->name : $u->username);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
	body { font-family: Arial, Helvetica, sans-serif; font-size: 10pt; color: #000; background: #fff; }
	table { border-collapse: collapse; width: 100%; margin-bottom: 18pt; }
	th, td { border: 1px solid #999; padding: 3pt 5pt; vertical-align: top; text-align: left; }
	th { background: #e8e8e8; width: 16%; font-weight: bold; }
	.title { background: #c8d7e8; font-size: 12pt; }
	.note-head { background: #f2f2f2; font-weight: normal; }
	.page { page-break-after: always; }
	.page:last-child { page-break-after: auto; }
</style>
</head>
<body>
@foreach ($tickets as $ticket)
@php($fields = CustomFields::readable($viewer, $ticket->project))
@php($values = CustomFields::values($ticket))
<div class="page">
<table>
	<tr><td class="title" colspan="6"><b>{{ $ticket->displayId() }}: {{ $ticket->summary }}</b></td></tr>
	<tr><th>ID</th><td>{{ $ticket->displayId() }}</td><th>{{ __('Progetto') }}</th><td>{{ $ticket->project->name }}</td><th>{{ __('Categoria') }}</th><td>{{ $ticket->category?->name }}</td></tr>
	<tr><th>{{ __('Segnalata da') }}</th><td>{{ $name($ticket->reporter) }}</td><th>{{ __('Assegnata a') }}</th><td>{{ $name($ticket->handler) }}</td><th>{{ __('Visibilità') }}</th><td>{{ $ticket->is_private ? __('privato') : __('pubblico') }}</td></tr>
	<tr><th>{{ __('Priorità') }}</th><td>{{ $ticket->priorityLabel() }}</td><th>{{ __('Gravità') }}</th><td>{{ $ticket->severityLabel() }}</td><th>{{ __('Riproducibilità') }}</th><td>{{ \App\Support\Fields::labels('reproducibilities')[$ticket->reproducibility] ?? '' }}</td></tr>
	<tr><th>{{ __('Stato') }}</th><td>{{ $ticket->status->label() }}</td><th>{{ __('Motivazione') }}</th><td>{{ \App\Support\Fields::labels('resolutions')[$ticket->resolution] ?? '' }}</td><th>{{ __('Data di scadenza') }}</th><td>{{ $ticket->due_date ? TicketUi::dateTime($ticket->due_date) : '' }}</td></tr>
	<tr><th>{{ __('Inserita il') }}</th><td>{{ TicketUi::dateTime($ticket->created_at) }}</td><th>{{ __('Ultimo aggiornamento') }}</th><td>{{ TicketUi::dateTime($ticket->updated_at) }}</td><th>{{ __('Etichette') }}</th><td>{{ $ticket->tags->pluck('name')->implode(', ') }}</td></tr>
	<tr><th>{{ __('Versione del prodotto') }}</th><td>{{ $ticket->version?->name }}</td><th>{{ __('Assegnata alla versione') }}</th><td>{{ $ticket->targetVersion?->name }}</td><th>{{ __('Risolta nella versione') }}</th><td>{{ $ticket->fixedInVersion?->name }}</td></tr>
@foreach ($fields as $field)
	<tr><th>{{ $field->name }}</th><td colspan="5">{{ CustomFields::display($field, $values[$field->id] ?? null) }}</td></tr>
@endforeach
	<tr><th>{{ __('Riassunto') }}</th><td colspan="5">{{ $ticket->summary }}</td></tr>
	<tr><th>{{ __('Descrizione') }}</th><td colspan="5"><x-formatted :text="$ticket->description" /></td></tr>
@if (filled($ticket->steps_to_reproduce))
	<tr><th>{{ __('Passaggi per riprodurre l\'anomalia') }}</th><td colspan="5"><x-formatted :text="$ticket->steps_to_reproduce" /></td></tr>
@endif
@if (filled($ticket->additional_info))
	<tr><th>{{ __('Ulteriori informazioni') }}</th><td colspan="5"><x-formatted :text="$ticket->additional_info" /></td></tr>
@endif
@if ($ticket->attachments->isNotEmpty())
	<tr><th>{{ __('File allegati') }}</th><td colspan="5">@foreach ($ticket->attachments->whereNull('note_id') as $file){{ __(':filename (:size byte)', ['filename' => $file->filename, 'size' => \App\Support\Locales::number($file->size)]) }}@if (! $loop->last)<br>@endif @endforeach</td></tr>
@endif
</table>
@php($ticketNotes = $notes($ticket))
@if ($ticketNotes->isNotEmpty())
<table>
	<tr><td class="title" colspan="2"><b>{{ __('Note') }}</b></td></tr>
@foreach ($ticketNotes as $note)
	<tr><th class="note-head">{{ $name($note->user) }}<br>{{ TicketUi::dateTime($note->created_at) }}@if ($note->is_private)<br>{{ __('(privata)') }}@endif</th><td><x-formatted :text="$note->body" /></td></tr>
@endforeach
</table>
@endif
</div>
@endforeach
</body>
</html>
