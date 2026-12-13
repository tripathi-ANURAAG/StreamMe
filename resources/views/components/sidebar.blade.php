@php
    $viewer = auth()->user();
    $links = [
        ['home', 'home', 'Home'], ['subscriptions', 'subscriptions', 'Subscriptions'], ['history', 'history', 'Watch history'],
        ['liked', 'like', 'Liked videos'], ['playlists', 'playlist', 'Playlists'],
        ['downloads', 'download', 'Downloads'], ['studio', 'studio', 'Creator Studio'],
        ['upload', 'upload', 'Upload video'], ['studio.videos', 'video', 'My videos'],
        ['studio.analytics', 'views', 'Analytics'], ['channels.index', 'user', 'My channels'],
        ['settings.channel', 'settings', 'Channel settings'],
    ];
    $channels = $viewer
        ? $viewer->subscribedChannels()->whereHas('user')->orderBy('name')->limit(12)->get()
        : App\Models\Channel::whereHas('user')->withCount('subscribers')->orderByDesc('subscribers_count')->orderBy('id')->limit(6)->get();
@endphp
<nav id="side-nav" aria-label="Main">
    @foreach($links as [$route, $icon, $label])
        @if($route === 'studio')<hr><h2>Creator</h2>@endif
        <a href="{{ route($route) }}" @if(request()->routeIs(in_array($route, ['studio.videos','playlists']) ? $route.'*' : $route)) aria-current="page" @endif>
            <x-icon :name="$icon"/>{{ $label }}
        </a>
    @endforeach
    @if($viewer?->activeChannel)
        <a href="{{ route('channel.show', $viewer->activeChannel->handle) }}"><x-icon name="user"/>Your channel</a>
    @endif
    @if($channels->isNotEmpty())
        <hr><h2>{{ $viewer ? 'Subscriptions' : 'Discover channels' }}</h2>
        @foreach($channels as $channel)
            <a href="{{ route('channel.show', $channel->handle) }}">
                <x-avatar :channel="$channel" :size="27"/><span class="text-truncate">{{ $channel->name }}</span>
            </a>
        @endforeach
    @endif
    @guest
        <hr>
        <a href="{{ route('register') }}"><x-icon name="user"/>Create account</a>
    @endguest
</nav>
