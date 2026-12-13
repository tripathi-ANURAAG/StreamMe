@extends('layouts.app')
@section('title', 'My videos')
@section('content')
<div class="section-heading">
    <h1>My videos</h1>
    <a class="btn btn-danger" href="{{ route('upload') }}"><x-icon name="upload"/> Upload video</a>
</div>
<div class="video-grid">
    @forelse($videos as $video)
        <article class="panel p-3">
            <a class="poster" href="{{ route('studio.videos.show', $video) }}">
                <img alt="{{ $video->title }}" loading="lazy" src="{{ $video->thumbnail_path ? $video->thumbnailUrl() : asset('storage/poster.svg') }}">
                <span>{{ ucfirst($video->visibility) }}</span>
            </a>
            <h3 class="mt-3"><a href="{{ route('studio.videos.show', $video) }}">{{ $video->title }}</a></h3>
            <p class="muted">{{ number_format($video->views) }} views · {{ $video->created_at->format('M j, Y') }}</p>
            <div class="actions">
                <a class="btn soft" href="{{ route('studio.videos.edit', $video) }}"><x-icon name="edit"/> Edit</a>
                <button class="btn danger" data-delete="{{ route('studio.videos.destroy', $video) }}" data-title="{{ $video->title }}"><x-icon name="trash"/> Delete</button>
            </div>
        </article>
    @empty
        <p class="empty">Your uploaded videos will appear here.</p>
    @endforelse
</div>
{{ $videos->links() }}
<x-delete-video/>
@endsection
