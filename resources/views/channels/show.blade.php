@extends('layouts.app')
@section('title', $channel->name)
@section('content')
    <div class="cover">
        @if(\App\Support\Media::available($channel->cover))<img alt="" src="{{ $channel->imageUrl('banner') }}">@endif
    </div>
    <header class="channel-head">
        <x-avatar :channel="$channel" :size="124"/>
        <div class="channel-meta">
            <h1>{{ $channel->name }}</h1>
            <div class="muted">{{ '@'.$channel->handle }} · {{ number_format($channel->subscribers_count) }} {{ Str::plural('subscriber', $channel->subscribers_count) }} · {{ $channel->videos_count }} {{ Str::plural('video', $channel->videos_count) }}</div>
            @if($channel->description)<p>{{ $channel->description }}</p>@endif
        </div>
        <div class="actions"><x-subscribe :channel="$channel" :subscribed="$subscribed"/></div>
    </header>
    <nav class="tabs" aria-label="Channel sections">
        @foreach(['videos','playlists','about'] as $section)
            <a href="{{ route('channel.show', [$channel->handle, 'tab' => $section]) }}" @if($tab === $section) aria-current="page" @endif>{{ ucfirst($section) }}</a>
        @endforeach
    </nav>
    @if($tab === 'videos')
        <nav class="chips" aria-label="Sort videos">
            @foreach(['latest','popular','oldest'] as $option)
                <a href="{{ route('channel.show', [$channel->handle, 'sort' => $option]) }}" @if($sort === $option) aria-current="true" @endif>{{ ucfirst($option) }}</a>
            @endforeach
        </nav>
        <div class="video-grid four">
            @forelse($videos as $video)
                <x-video-card :video="$video" compact/>
            @empty
                <div class="empty">No public videos yet.</div>
            @endforelse
        </div>
        {{ $videos->links() }}
    @elseif($tab === 'playlists')
        @forelse($playlists as $playlist)
            <section class="playlist">
                <h2><a href="{{ route('playlists.show', $playlist) }}">{{ $playlist->title }} <x-icon name="chevron"/></a></h2>
                <p class="muted">{{ $playlist->description }}</p>
                <div class="video-grid four">
                    @forelse($playlist->videos as $video)
                        <x-video-card :video="$video"/>
                    @empty
                        <p class="muted">No public videos in this playlist.</p>
                    @endforelse
                </div>
            </section>
        @empty
            <div class="empty">No public playlists yet.</div>
        @endforelse
        {{ $playlists->links() }}
    @else
        <section class="panel mt-4">
            <h2>About {{ $channel->name }}</h2>
            <p class="multiline">{{ $channel->description }}</p>
            @if($channel->tags)<p class="muted">{{ implode(' · ', $channel->tags) }}</p>@endif
            @if($channel->country)<p>{{ $channel->country->country }}</p>@endif
            <span class="muted">Joined {{ $channel->created_at->format('M j, Y') }}</span>
        </section>
    @endif
@endsection
