@extends('layouts.app')
@section('title', $playlist->title)
@section('content')
    @if($owner)<a class="back" href="{{ route('playlists') }}"><x-icon name="back"/> Playlists</a>@endif
    <header class="panel mb-4">
        <h1>{{ $playlist->title }}</h1>
        <div class="section-heading">
            <a class="channel-link" href="{{ route('channel.show', $playlist->channel->handle) }}"><x-avatar :channel="$playlist->channel"/> {{ $playlist->channel->name }}</a>
            <span class="muted">{{ ucfirst($playlist->visibility) }} · {{ $videos->total() }} {{ Str::plural('video', $videos->total()) }}</span>
        </div>
        @if($playlist->description)<p class="multiline">{{ $playlist->description }}</p>@endif
    </header>
    <div class="video-grid">
        @forelse($videos as $video)
            <x-video-card :video="$video"/>
        @empty
            <div class="empty">No available videos in this playlist. <a href="{{ route('home') }}">Browse videos</a></div>
        @endforelse
    </div>
    {{ $videos->links() }}
@endsection
