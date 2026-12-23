{{-- roadmap_page.php --}}
@extends('layouts.app')

@section('content')
<div class="col-md-12 col-xs-12">
@forelse ($sections as $section)
<div class="page-header"><h1><strong>{{ $section['project']->name }}</strong> {{ __('- Roadmap') }}</h1></div>
@foreach ($section['blocks'] as $block)
@php
    $version = $block['version'];
    $total = $block['total'];
    $percent = $total > 0 ? (int) floor($block['resolved'] * 100 / $total) : 0;
    $progress = __(':count di :total anomalie risolte', ['count' => $block['resolved'], 'total' => $total]);
    $link = route('tickets.index', ['temporary' => 'y', 'project_id' => [$section['project']->id], 'target_version' => [$version->name], 'status' => [0]]);
@endphp
<div id="roadmap_{{ $version->id }}" class="widget-box widget-color-blue2 "><div class="widget-header widget-header-small">
<h4 class="widget-title lighter"><i class="fa fa-road ace-icon" ></i><a class="white" href="{{ route('roadmap', ['project_id' => $section['project']->id]) }}">{{ $section['project']->name }}</a> - <a class="white" href="{{ route('roadmap', ['version_id' => $version->id]) }}">{{ $version->name }}</a>&#32;</h4>
<div class="widget-toolbar"><a data-action="collapse" href="#"><i class="fa fa-chevron-up 1 ace-icon bigger-125" ></i></a></div><div class="widget-toolbar" title="{{ $progress }}">{{ $percent }}%</div></div>
<div class="widget-body"><div class="widget-toolbox padding-8 clearfix">
<div class="pull-left"><i class="fa fa-calendar-o fa-lg" ></i> {{ $version->released_at ? __('Prevista per il rilascio :date', ['date' => $version->released_at->format('Y-m-d')]) : '' }}</div>
<div class="btn-toolbar pull-right"><a class="btn btn-primary btn-white btn-round btn-xs" href="{{ $link }}">{{ __('Visualizza anomalie') }}</a><a class="btn btn-primary btn-white btn-round btn-xs" href="{{ route('roadmap', ['version_id' => $version->id]) }}">{{ $version->name }}</a><a class="btn btn-primary btn-white btn-round btn-xs" href="{{ route('roadmap', ['project_id' => $section['project']->id]) }}">{{ $section['project']->name }}</a></div>
</div>
<div class="widget-main">@if (filled($version->description))<div class="alert alert-warning"><x-formatted :text="$version->description" /></div>@endif<div class="space-4"></div><div class="col-md-7 col-xs-12 no-padding"><div class="progress progress-large progress-striped{{ $percent < 55 ? ' is-low' : '' }}" data-percent="{{ $percent }}%" ><div class="progress-bar progress-bar-success" style="width:{{ $percent }}%"></div></div></div><div class="clearfix"></div><ul class="roadmap">
@foreach ($block['tickets'] as $ticket)
<li>@if ($ticket->status->type !== \App\Enums\StatusType::Open)<s>@endif @include('changelog.issue')@if ($ticket->status->type !== \App\Enums\StatusType::Open)</s>@endif</li>
@endforeach
@if ($block['total'] > $block['tickets']->count())
<li>{{ __('… e altre :block: aprile con «Visualizza anomalie».', ['block' => $block['total'] - $block['tickets']->count()]) }}</li>
@endif
</ul>
</div><div class="widget-toolbox padding-8 clearfix">{{ $progress }} <a class="btn btn-primary btn-white btn-round btn-xs" href="{{ $link }}">{{ __('Visualizza anomalie') }}</a></div></div></div><div class="space-10"></div>
@endforeach
@empty
<br /><p class="lead">{{ $isManager ? __('Nessuna informazione sui Rilasci è disponibile. Le anomalie vengono riportate se i progetti hanno versioni e se le anomalie hanno impostato "assegnata alla versione"') : __('Nessuna informazione sui Rilasci è disponibile') }}</p>
@endforelse
</div>
@endsection
