<header class="topbar">
    <div class="brand-group">
        <button class="icon-btn" id="nav-toggle" aria-controls="side-nav" aria-expanded="true" aria-label="Toggle navigation"><x-icon name="menu"/></button>
        <x-brand />
    </div>
    <x-search />
    <div class="top-actions">
        <button class="icon-btn" id="theme-toggle" aria-label="Switch theme"><x-icon name="moon" class="moon"/><x-icon name="sun" class="sun"/></button>
        @auth
            <a class="btn soft studio-shortcut" href="{{ route('upload') }}"><x-icon name="upload"/> Upload</a>
            @php($unread = auth()->user()->notifications()->whereNull('read_at')->whereHas('video', fn ($q) => $q->discoverable())->count())
            <a class="icon-btn position-relative" href="{{ route('notifications') }}" aria-label="Notifications, {{ $unread }} unread">
                <x-icon name="bell"/>
                @if($unread)<span class="badge rounded-pill text-bg-danger position-absolute top-0 end-0">{{ $unread > 99 ? '99+' : $unread }}</span>@endif
            </a>
            <div class="dropdown">
                <button class="account" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu">
                    <x-avatar :channel="auth()->user()->activeChannel" :size="36"/>
                </button>
                <div class="dropdown-menu dropdown-menu-end shadow-sm">
                    <strong class="dropdown-header text-truncate">{{ auth()->user()->name }}</strong>
                    <a class="dropdown-item" href="{{ route('profile') }}">Profile and security</a>
                    <a class="dropdown-item" href="{{ route('channels.index') }}">My channels</a>
                    @if($channel = auth()->user()->activeChannel)
                        <a class="dropdown-item" href="{{ route('channel.show', $channel->handle) }}">Your channel</a>
                    @endif
                    <a class="dropdown-item" href="{{ route('studio') }}">Creator Studio</a>
                    <a class="dropdown-item" href="{{ route('settings.channel') }}">Channel settings</a>
                    <hr class="dropdown-divider">
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="dropdown-item"><x-icon name="logout"/> Log out</button></form>
                </div>
            </div>
        @else
            @if(request()->routeIs('login'))
                <a class="btn btn-danger" href="{{ route('register') }}">Sign up</a>
            @else
                <a class="btn btn-danger" href="{{ route('login') }}"><x-icon name="user"/> Log in</a>
            @endif
        @endauth
    </div>
</header>
