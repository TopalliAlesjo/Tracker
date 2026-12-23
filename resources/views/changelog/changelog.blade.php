{{-- changelog_page.php --}}
@extends('layouts.app')

@section('content')
<div class="col-md-12 col-xs-12">
<div class="pull-right padding-8"><a class="btn btn-primary btn-white btn-round btn-sm" href="{{ route('changelog', array_filter(['project_id' => $projectId, 'show_obsolete' => $showObsolete ? null : 1])) }}">{{ $showObsolete ? __('Nascondi le versioni obsolete') : __('Mostra le versioni obsolete') }}</a></div>
@forelse ($sections as $section)
<div class="page-header"><h1><strong>{{ $section['project']->name }}</strong> {{ __('- Registro modifiche') }}</h1></div>
@foreach ($section['blocks'] as $block)
@php($version = $block['version'])
<div id="changelog_{{ $version->id }}" class="widget-box widget-color-blue2 "><div class="widget-header widget-header-small">
<h4 class="widget-title lighter"><i class="fa fa-retweet ace-icon" ></i><a class="white" href="{{ route('changelog', ['project_id' => $section['project']->id]) }}">{{ $section['project']->name }}</a> - <a class="white" href="{{ route('changelog', ['version_id' => $version->id]) }}">{{ $version->name }}</a>@if ($version->is_obsolete) <span class="label label-grey">{{ __('obsoleta') }}</span>@endif </h4>
<div class="widget-toolbar"><a data-action="collapse" href="#"><i class="fa fa-chevron-up 1 ace-icon bigger-125" ></i></a></div></div>
<div class="widget-body"><div class="widget-toolbox padding-8 clearfix">
<div class="pull-left"><i class="fa fa-calendar-o fa-lg" ></i> {{ $version->released_at ? __('Rilasciata').' '.$version->released_at->format('Y-m-d') : __('Non ancora rilasciato') }}</div>
<div class="btn-toolbar pull-right"><a class="btn btn-primary btn-white btn-round btn-xs" href="{{ route('tickets.index', ['temporary' => 'y', 'project_id' => [$section['project']->id], 'fixed_in_version' => [$version->name], 'status' => [0]]) }}">{{ __('Visualizza anomalie') }}</a><a class="btn btn-primary btn-white btn-round btn-xs" href="{{ route('changelog', ['version_id' => $version->id]) }}">{{ $version->name }}</a><a class="btn btn-primary btn-white btn-round btn-xs" href="{{ route('changelog', ['project_id' => $section['project']->id]) }}">{{ $section['project']->name }}</a></div>
</div>
<div class="widget-main">@if (filled($version->description))<div class="alert alert-warning"><x-formatted :text="$version->description" /></div>@endif<ul class="changelog">
@foreach ($block['tickets'] as $ticket)
<li>@include('changelog.issue')</li>
@endforeach
@if ($block['total'] > $block['tickets']->count())
<li>{{ __('… e altre :block: aprile con «Visualizza anomalie».', ['block' => $block['total'] - $block['tickets']->count()]) }}</li>
@endif
</ul>
</div><div class="widget-toolbox padding-8 clearfix"> {{ trans_choice(':count anomalia|:count anomalie', $block['total']) }} <a class="btn btn-primary btn-white btn-round btn-xs" href="{{ route('tickets.index', ['temporary' => 'y', 'project_id' => [$section['project']->id], 'fixed_in_version' => [$version->name], 'status' => [0]]) }}">{{ __('Visualizza anomalie') }}</a></div></div></div><div class="space-10"></div>
@endforeach
@empty
<br /><p class="lead">{{ $isManager ? __('Nessun registro modifiche disponibile. Le anomalie vengono riportate se i progetti hanno versioni e se le anomalie sono state risolte con "risolto in versione" impostato.') : __('Il registro non contiene nessuna informazione') }}</p>
@endforelse
</div>
@endsection
