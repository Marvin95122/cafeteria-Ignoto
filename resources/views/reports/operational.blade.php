@extends('layouts.admin')
@section('title', $title.' · Reportes IGNOTO')

@section('content')
<div class="report-executive">
    @include('reports.partials.heading', ['routeSection' => $section])

    @include('reports.partials.filters', ['routeSection' => $section])

    @include('reports.partials.metrics')
    <p class="report-observation">{{ $observation }}</p>
    @include('reports.partials.comparison')

    <section class="report-panel">
        <h2>{{ $chart['title'] }}</h2>
        @include('reports.partials.bar-chart')
    </section>
    @foreach($tables as $table)
        <section class="report-panel">
            <h2>{{ $table['title'] }}</h2>
            <div class="report-table-scroll" tabindex="0" role="region" aria-label="{{ $table['title'] }}">
                @include('reports.partials.data-table')
            </div>
        </section>
    @endforeach
</div>
@endsection
