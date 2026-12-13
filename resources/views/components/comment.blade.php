@props(['comment', 'video'])
<div class="actions">
    <strong>{{ $comment->user?->name ?? 'Deleted account' }}</strong>
    <small>· {{ $comment->created_at->diffForHumans() }}</small>
    @if(auth()->id() === $comment->user_id)
        <form class="ms-auto" method="POST" action="{{ route('watch.comment.destroy', [$video->public_id, $comment]) }}" data-confirm="Delete your comment?">
            @csrf @method('DELETE')
            <button class="btn danger"><x-icon name="trash"/> Delete</button>
        </form>
    @endif
</div>
<p class="multiline">{{ $comment->body }}</p>
