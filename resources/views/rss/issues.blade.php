{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>' !!}
<rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/">
<channel>
<title>{{ $title }}</title>
<link>{{ $link }}</link>
<description>{{ __('Anomalie di :app', ['app' => config('app.name')]) }}</description>
<language>{{ app()->getLocale() }}</language>
<generator>{{ config('app.name') }}</generator>
@foreach ($tickets as $ticket)
<item>
<title>{{ $ticket->displayId() }}: {{ $ticket->summary }}</title>
<link>{{ route('tickets.show', $ticket) }}</link>
<guid isPermaLink="true">{{ route('tickets.show', $ticket) }}</guid>
<description>{{ \Illuminate\Support\Str::limit($ticket->description, 1000) }}</description>
<category>{{ $ticket->project->name }}{{ $ticket->category ? ' - '.$ticket->category->name : '' }}</category>
<dc:creator>{{ $ticket->reporter->name ?? $ticket->reporter->username ?? '' }}</dc:creator>
<pubDate>{{ $ticket->updated_at->toRfc2822String() }}</pubDate>
</item>
@endforeach
</channel>
</rss>
