@extends('layouts.app')
@section('title', 'Creator Studio')
@section('content')
    <div class="section-heading">
        <h1>Creator Studio</h1>
        <div class="actions">
            <a class="btn soft" href="{{ route('settings.channel') }}"><x-icon name="settings"/> Channel settings</a>
            <a class="btn btn-danger" href="{{ route('upload') }}"><x-icon name="upload"/> Upload video</a>
        </div>
    </div>
    <section aria-label="All-time analytics" class="metrics">
        @foreach(['videos'=>'video', 'views'=>'views', 'likes'=>'like', 'comments'=>'comments'] as $metric => $icon)
            <div class="panel metric">
                <x-icon :name="$icon"/>
                <span>{{ ucfirst($metric) }}</span>
                <strong>{{ number_format($stats->$metric ?? 0) }}</strong>
            </div>
        @endforeach
    </section>
    <div class="field-pair mt-3">
        <a class="panel" href="{{ route('channels.index') }}"><h2 class="mb-2">Your channels <x-icon name="chevron"/></h2>
            {{ number_format($stats->videos) }} videos · {{ number_format($subscribers) }} subscribers</a>
        <a class="panel" href="{{ route('studio.analytics') }}"><h2 class="mb-2">Last 28 days <x-icon name="chevron"/></h2>
            {{ number_format($recent->views) }} views · {{ number_format($recent->seconds / 3600, 2) }} hours watched</a>
    </div>
    <x-week :week="$week"/>
    <h2 class="mt-4 mb-3"><a href="{{ route('studio.videos') }}">Your videos <x-icon name="chevron"/></a></h2>
    <div class="panel video-table">
        <div class="video-row table-head" aria-hidden="true">
            <span>Video</span><span>Visibility</span><span>Views</span><span>Likes</span><span>Comments</span><span>Actions</span>
        </div>
        @forelse($videos as $video)
            <article class="video-row">
                <a class="video-title" href="{{ route('studio.videos.show', $video) }}">
                    @if($video->thumbnail_path)<img alt="" loading="lazy" src="{{ $video->thumbnailUrl() }}">@endif
                    <div><h3>{{ $video->title }}</h3><small>{{ $video->channel->name }} · {{ $video->created_at->format('M j, Y') }}</small></div>
                </a>
                <span class="visibility">{{ ucfirst($video->visibility) }}</span>
                <span>{{ number_format($video->views) }} <small>views</small></span>
                <span>{{ number_format($video->likes_count) }} <small>likes</small></span>
                <span>{{ number_format($video->comments_count) }} <small>comments</small></span>
                <div class="actions">
                    <a class="icon-btn" aria-label="Edit {{ $video->title }}" title="Edit video" href="{{ route('studio.videos.edit', $video) }}"><x-icon name="edit"/></a>
                    <button class="icon-btn danger" aria-label="Delete {{ $video->title }}" title="Delete video" data-delete="{{ route('studio.videos.destroy', $video) }}" data-title="{{ $video->title }}"><x-icon name="trash"/></button>
                </div>
            </article>
        @empty
            <div class="empty">Your uploaded videos will appear here.</div>
        @endforelse
    </div>
    {{ $videos->links() }}
    <x-delete-video/>
@endsection
