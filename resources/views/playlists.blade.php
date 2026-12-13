@extends('layouts.app')
@section('title', 'Playlists')
@section('content')
    <h1>Playlists</h1>
    @forelse($playlists as $playlist)
        <section class="playlist">
            <div class="section-heading">
                <h2><a href="{{ route('playlists.show', $playlist) }}">{{ $playlist->title }}</a></h2>
                <a class="btn soft" href="{{ route('playlists.show', $playlist) }}">View playlist <x-icon name="chevron"/></a>
            </div>
            <p class="muted">{{ ucfirst($playlist->visibility) }} · {{ $playlist->videos_count }} {{ Str::plural('video', $playlist->videos_count) }}</p>
            <div class="video-grid">
                @forelse($playlist->videos as $video)
                    <x-video-card :video="$video"/>
                @empty
                    <p class="muted">No available videos in this playlist.</p>
                @endforelse
            </div>
        </section>
    @empty
        <div class="empty"><x-icon name="playlist"/><h2>No playlists yet</h2><p>Choose Save on a video to create your first playlist.</p><a href="{{ route('home') }}">Browse videos</a></div>
    @endforelse
    {{ $playlists->links() }}
@endsection
