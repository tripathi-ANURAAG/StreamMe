@extends('layouts.app')
@section('title', $video->title)
@push('scripts')
    <script defer src="{{ asset('assets/js/watch.js') }}"></script>
    @auth
        <script defer src="{{ asset('assets/js/downloads.js') }}"></script>
    @endauth
@endpush
@section('content')
@php
    $id = $video->public_id;
    $available = \App\Support\Media::available($video->video_path);
    $watchUrl = route('watch', $id);
    $loginUrl = route('login', ['watch' => $id]);
@endphp
@yield('creator')
<div class="watch-grid">
    <article>
        @if($available)
            <video class="player" controls playsinline preload="metadata" data-play="{{ route('play', $id) }}"
                   data-progress="{{ route('progress', $id) }}" poster="{{ $video->thumbnailUrl() }}"
                   src="{{ route('media', [$id, 'video']) }}">Your browser does not support HTML5 video.</video>
        @else
            <p class="alert alert-warning">This video is no longer available on this server. Its temporary storage has been cleared.</p>
        @endif
        <div class="watch-info">
            <span class="muted"><x-icon name="views"/> <span id="views">{{ number_format($video->views) }}</span> <span id="view-label">{{ Str::plural('view', $video->views) }}</span>
                · <x-video-age :video="$video"/>
                @if($video->visibility !== 'public') · {{ ucfirst($video->visibility) }} @endif
            </span>
            @if($available)
                <label class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="autoplay">Autoplay</label>
            @endif
        </div>
        <h1>{{ $video->title }}</h1>
        <div class="watch-channel">
            <a class="channel-link" href="{{ route('channel.show', $channel->handle) }}">
                <x-avatar :channel="$channel" :size="48"/>
                <div>{{ $channel->name }}<small id="subscriber-count">{{ number_format($channel->subscribers_count) }} {{ Str::plural('subscriber', $channel->subscribers_count) }}</small></div>
            </a>
            <div class="actions" id="subscription"><x-subscribe :channel="$channel" :subscribed="$subscribed" :watch="$id"/></div>
        </div>
        <div class="watch-actions actions" data-login="{{ auth()->guest() ? $loginUrl : '' }}" data-reaction="{{ route('watch.reaction', $id) }}">
            <div class="vote-pair">
                <button type="button" data-vote="like" aria-pressed="{{ $reaction === true ? 'true' : 'false' }}"><x-icon name="like"/> Like <span>{{ number_format($video->positive) }}</span></button>
                <button type="button" data-vote="dislike" aria-pressed="{{ $reaction === false ? 'true' : 'false' }}"><x-icon name="like"/> Dislike <span>{{ number_format($video->negative) }}</span></button>
            </div>
            <button type="button" class="btn soft rounded-pill" id="share" aria-label="Share" data-link="{{ $watchUrl }}"><x-icon name="share"/> <span>Share</span></button>
            @if($available && auth()->check())
                <button type="button" class="btn soft rounded-pill" id="download" aria-label="Download"
                        data-video="{{ $id }}" data-title="{{ $video->title }}" data-channel="{{ $channel->name }}"
                        data-duration="{{ $video->duration }}" disabled>
                    <x-icon name="download"/><span>Download</span>
                </button>
            @elseif($available)
                <a href="{{ $loginUrl }}" class="btn soft rounded-pill" aria-label="Log in to download"><x-icon name="download"/><span>Download</span></a>
            @endif
            <button type="button" class="btn soft rounded-pill" id="save" aria-label="Save to playlist"><x-icon name="bookmark"/> <span>Save</span></button>
        </div>
        <div id="watch-status" role="status"></div>
        @auth
            <div id="download-status" class="muted" role="status"></div>
        @endauth
        <input id="share-link" value="{{ $watchUrl }}" readonly aria-label="Share link" class="form-control mb-3" hidden>
        @if($video->description || $video->tags)
            <section class="video-description">
                <p class="multiline">{{ $video->description }}</p>
                @foreach($video->tags ?? [] as $tag)<span class="muted">#{{ $tag }}</span> @endforeach
            </section>
        @endif
        <section id="comments">
            <div class="section-heading">
                <h2>Comments ({{ number_format($video->comments_count) }})</h2>
                <div class="actions">
                    <a class="{{ $popular ? 'muted' : 'fw-semibold' }}" href="{{ $watchUrl }}#comments">Latest</a>
                    <a class="{{ $popular ? 'fw-semibold' : 'muted' }}" href="{{ $watchUrl }}?comments=popular#comments">Popular</a>
                </div>
            </div>
            @auth
                <form class="comment-form" action="{{ route('watch.comment', $id) }}" method="POST">
                    @csrf
                    <textarea class="form-control" rows="2" required maxlength="2000" name="body" aria-label="Comment" placeholder="Add a comment…"></textarea>
                    <button class="btn btn-danger">Comment</button>
                </form>
            @else
                <a href="{{ $loginUrl }}" class="btn soft">Log in to comment</a>
            @endauth
            @foreach($comments as $comment)
                <article class="thread">
                    @if($comment->trashed())
                        <small>Comment deleted by its author</small>
                    @else
                        <x-comment :comment="$comment" :video="$video"/>
                    @endif
                    @foreach($comment->replies as $reply)
                        <div class="reply">
                            <x-comment :comment="$reply" :video="$video"/>
                        </div>
                    @endforeach
                    @if(auth()->check() && ! $comment->trashed())
                        <details>
                            <summary>Reply</summary>
                            <form class="comment-form" method="POST" action="{{ route('watch.comment', $id) }}">
                                @csrf
                                <input type="hidden" name="parent_id" value="{{ $comment->id }}">
                                <textarea class="form-control" rows="2" name="body" required maxlength="2000" placeholder="Write a reply…" aria-label="Reply"></textarea>
                                <button class="btn soft">Reply</button>
                            </form>
                        </details>
                    @endif
                </article>
            @endforeach
            {{ $comments->links() }}
        </section>
    </article>
    <aside class="up-next" aria-label="Up next">
        <h2>Up next</h2>
        @forelse($related as $item)
            <a href="{{ route('watch', $item->public_id) }}" class="suggestion">
                <div class="poster">
                    <img src="{{ $item->thumbnail_path ? $item->thumbnailUrl() : asset('storage/poster.svg') }}" alt="" loading="lazy">
                    <span>{{ intdiv($item->duration, 60) }}:{{ sprintf('%02d', $item->duration % 60) }}</span>
                </div>
                <div>
                    <h3>{{ $item->title }}</h3>
                    <small>{{ $item->channel->name }}</small>
                    <small>{{ number_format($item->views) }} {{ Str::plural('view', $item->views) }} · <x-video-age :video="$item"/></small>
                </div>
            </a>
        @empty
            <p class="muted">No other public videos yet.</p>
        @endforelse
    </aside>
</div>
@auth
    <dialog id="playlist-picker" aria-labelledby="playlist-title">
        <div class="section-heading">
            <h2 id="playlist-title">Save to playlist</h2>
            <button class="icon-btn" aria-label="Close" type="button" data-close><x-icon name="close"/></button>
        </div>
        <div class="playlist-options">
            @foreach($playlists as $playlist)
                <label><input type="checkbox" value="{{ $playlist->id }}" @checked($playlist->saved)> {{ $playlist->title }}</label>
            @endforeach
        </div>
        <div role="status" id="playlist-status"></div>
        <form class="fields" id="create-playlist" method="POST" action="{{ route('watch.playlists', $id) }}">
            @csrf
            <label>New playlist<input name="title" required maxlength="150" placeholder="Playlist title"></label>
            <label>Visibility<select name="visibility"><option value="private">Private</option><option value="public">Public</option></select></label>
            <button class="btn btn-danger">Create and save</button>
        </form>
        <a href="{{ route('playlists') }}" class="btn soft w-100 mt-2">View my playlists</a>
    </dialog>
@endauth
@endsection
