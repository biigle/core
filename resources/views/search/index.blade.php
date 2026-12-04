@extends('app')

@section('title') Search @if($query) - {{$query}} @endif @stop

@section('content')
<div class="container">
    <div class="row">
        <div class="col-xs-12">
            <form class="search-form" action="{{route('search')}}" method="GET">
                <div class="input-group">
                    <div class="input-group-addon"><i class="fa fa-search"></i></div>
                    <input class="form-control" type="text" name="q" placeholder="Search BIIGLE" value="{{$query}}">
                    @if ($query)
                        <div class="input-group-btn">
                            <a class="btn btn-default" href="{{route('search', ['t' => $type])}}" title="Clear search term"><i class="fa fa-times"></i></a>
                        </div>
                    @endif
                </div>
                @if ($type)
                    <input type="hidden" name="t" value="{{$type}}">
                @endif
                <button type="submit" class="btn btn-success">Search</button>
            </form>
        </div>
    </div>
    <div class="row">
        <nav class="col-sm-3 search-categories" aria-label="Search categories">
            <ul class="nav nav-pills nav-stacked">
                @include("search.projects-tab")
                @include("search.label-trees-tab")
                @include("search.volumes-tab")
                @include("search.annotations-tab")
                @include("search.videos-tab")
                @include("search.reports-tab")
                @can('sudo')
                    @include("search.exports-tab")
                @endcan
                @foreach (Modules::getViewMixins('searchTab') as $module => $nested)
                    @include("{$module}::searchTab")
                @endforeach
            </ul>
        </nav>
        <div class="col-sm-9">
            <div class="tab-content">
                @include("search.projects-content")
                @include("search.label-trees-content")
                @include("search.volumes-content")
                @include("search.annotations-content")
                @include("search.videos-content")
                @include("search.reports-content")
                @can('sudo')
                    @include("search.exports-content")
                @endcan
                @foreach (Modules::getViewMixins('searchTabContent') as $module => $nested)
                    @include("{$module}::searchTabContent")
                @endforeach
            </div>
            @if (isset($results))
                <nav class="text-center">
                    {{$results->links()}}
                </nav>
            @endif
        </div>
    </div>
</div>
@endsection
