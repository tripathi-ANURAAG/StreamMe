@props(['channel','subscribed','watch' => null])
@guest
    <a class="btn btn-danger rounded-pill" href="{{ route('login', $watch ? ['watch' => $watch] : ['channel' => $channel->handle]) }}">Log in to subscribe</a>
@else
    @if(auth()->id() === $channel->user_id)
        @if(auth()->user()->channel_id === $channel->id)
            <a class="btn soft rounded-pill" href="{{ route('settings.channel') }}"><x-icon name="edit"/> Edit channel</a>
        @endif
        <a class="btn btn-danger rounded-pill" href="{{ route('studio') }}">Creator Studio</a>
    @else
        <form action="{{ route($subscribed ? 'unsubscribe' : 'subscribe', $channel->handle) }}" method="POST">
            @csrf
            @method($subscribed ? 'DELETE' : 'PUT')
            <button class="btn rounded-pill {{ $subscribed ? 'soft' : 'btn-danger' }}">{{ $subscribed ? 'Unsubscribe' : 'Subscribe' }}</button>
        </form>
    @endif
@endguest
