@extends('home')
@section('title', $query === '' ? 'Search' : 'Search for '.$query)
@section('results')
    <div class="section-heading">
        <h1>{{ $query === '' ? 'Explore videos' : 'Results for “'.$query.'”' }}</h1>
        <span class="muted">{{ number_format($videos->total()) }} {{ Str::plural('video', $videos->total()) }}</span>
    </div>
    @if($channels->isNotEmpty())<h2 class="mb-3">Channels</h2>@endif
@endsection
