@extends('layouts.app')
@section('title', 'My channels')
@section('content')
<div class="editor">
    <div class="section-heading">
        <h1>Your channels</h1>
        <a class="btn btn-danger" href="{{ route('channels.create') }}">Add channel</a>
    </div>
    @foreach($channels as $channel)
        <article class="panel section-heading">
            <a class="channel-link" href="{{ route('channel.show', $channel->handle) }}">
                <x-avatar :channel="$channel" :size="50"/>
                <div>{{ $channel->name }}<small class="d-block">{{ '@'.$channel->handle }} · {{ $channel->videos_count }} {{ Str::plural('video', $channel->videos_count) }}</small></div>
            </a>
            @if(auth()->user()->channel_id === $channel->id)
                <div class="actions"><x-icon name="check"/> Active <a class="btn soft" href="{{ route('settings.channel') }}">Settings</a></div>
            @else
                <form method="POST" action="{{ route('settings.select') }}">
                    @csrf @method('PUT')
                    <button class="btn soft" name="channel_id" value="{{ $channel->id }}">Switch channel</button>
                </form>
            @endif
        </article>
    @endforeach
</div>
@endsection
