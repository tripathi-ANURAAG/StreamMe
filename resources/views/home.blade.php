@extends('layouts.app')
@section('title', $title ?? ($query ? 'Search' : 'Home'))
@section('content')
    @isset($categories)
        <nav class="chips" aria-label="Categories">
            @foreach(['' => 'All'] + $categories->pluck('name','slug')->all() as $slug => $label)
                <a href="{{ route($query === '' ? 'home' : 'search', array_filter(['category' => $slug, 'q' => $query], fn ($v) => $v !== '')) }}"
                   @if((string) $category === $slug) aria-current="true" @endif>{{ $slug === 'technology' ? 'Tech' : $label }}</a>
            @endforeach
        </nav>
    @endisset
    @hasSection('results')
        @yield('results')
    @elseif(isset($title))
        <div class="section-heading">
            <h1>{{ $title }}</h1>
            @if(request()->routeIs('history') && auth()->user()->watchHistories()->exists())
                <form method="POST" action="{{ route('history.clear') }}" data-confirm="Clear your entire watch history?">
                    @csrf @method('DELETE')
                    <button class="btn soft"><x-icon name="trash"/> Clear Watch History</button>
                </form>
            @endif
        </div>
    @else
        <h1 class="visually-hidden">Home</h1>
    @endif
    @if($channels->count())
        <div class="channel-results">
            @foreach($channels as $channel)
                <a href="{{ route('channel.show', $channel->handle) }}"><x-avatar :channel="$channel"/>{{ $channel->name }}</a>
            @endforeach
        </div>
    @endif
    <div class="video-grid">
        @forelse($videos as $video)
            <x-video-card :video="$video"/>
        @empty
            <div class="empty">
                <x-icon name="video"/>
                <h2>{{ match (request()->route()->getName()) {
                    'history' => 'No watch history yet', 'liked' => 'No liked videos yet',
                    'subscriptions' => 'No videos from subscriptions yet',
                    'home' => $category || $query !== '' ? 'No matching videos' : 'No videos yet',
                    default => 'No matching videos'
                } }}</h2>
                @if(request()->routeIs('home') && ! $category && $query === '')
                    <a href="{{ route('upload') }}">Upload a video</a>
                @else
                    <a href="{{ route('home') }}">Browse all videos</a>
                @endif
            </div>
        @endforelse
    </div>
    {{ $videos->links() }}
@endsection
