@props(['video', 'compact' => false])
<article class="movie">
    <a class="poster" href="{{ route('watch', $video->public_id) }}" aria-label="Watch {{ $video->title }}">
        @if($video->thumbnail_path)
            <img loading="lazy" src="{{ $video->thumbnailUrl() }}" alt="">
        @else
            <x-icon name="video"/>
        @endif
        <span>{{ intdiv($video->duration, 60) }}:{{ sprintf('%02d', $video->duration % 60) }}</span>
    </a>
    <div class="movie-caption">
        @unless($compact)
            <a href="{{ route('channel.show', $video->channel->handle) }}" aria-label="{{ $video->channel->name }}"><x-avatar :channel="$video->channel"/></a>
        @endunless
        <div>
            <h3><a href="{{ route('watch', $video->public_id) }}">{{ $video->title }}</a></h3>
            @unless($compact)<a class="muted" href="{{ route('channel.show', $video->channel->handle) }}">{{ $video->channel->name }}</a>@endunless
            <div class="muted">{{ number_format($video->views) }} {{ Str::plural('view', $video->views) }} · <x-video-age :video="$video"/></div>
        </div>
    </div>
</article>
