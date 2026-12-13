@extends('layouts.app')
@section('title', 'Notifications')
@section('content')
    <div class="section-heading">
        <h1>Notifications</h1>
        @if($notifications->total())
            <form method="POST" action="{{ route('notifications.read') }}">@csrf @method('PATCH')
                <button class="btn soft"><x-icon name="check"/> Mark all as read</button>
            </form>
        @endif
    </div>
    @forelse($notifications as $notice)
        <a class="panel channel-link mb-3" href="{{ route('watch', $notice->video->public_id) }}">
            <x-avatar :channel="$notice->video->channel"/>
            <div>
                @unless($notice->read_at)<span class="badge text-bg-danger">New</span>@endunless
                {{ $notice->video->channel->name }} uploaded {{ $notice->video->title }}
                <small class="d-block">{{ $notice->created_at->diffForHumans() }}</small>
            </div>
        </a>
    @empty
        <p class="empty">No new uploads from your subscriptions. <a href="{{ route('home') }}">Browse videos</a></p>
    @endforelse
    {{ $notifications->links() }}
@endsection
