@extends('watch')
@section('creator')
    <a href="{{ route('studio.videos') }}" class="back"><x-icon name="back"/> My videos</a>
    <header class="section-heading panel">
        <div>
            <h2>Video details</h2>
            <small>Uploaded {{ $video->created_at->format('M j, Y') }} · {{ number_format($video->view_events_sum_watched_seconds / 3600, 2) }} hrs watched</small>
        </div>
        <div class="actions">
            <a class="btn soft" href="{{ route('studio.videos.edit', $video) }}"><x-icon name="edit"/> Edit video</a>
            <button class="btn btn-danger" data-delete="{{ route('studio.videos.destroy', $video) }}" data-title="{{ $video->title }}">Delete video</button>
        </div>
    </header>
    <x-delete-video/>
@endsection
