@extends('layouts.app')
@section('title', 'Upload video')
@push('scripts')
    <script defer src="{{ asset('assets/js/upload.js') }}"></script>
@endpush
@section('content')
<div class="editor upload">
    <div class="section-heading">
        <h1>Upload new video</h1>
        <a href="{{ route('channel.show', $channel->handle) }}" class="channel-link"><x-avatar :channel="$channel"/> {{ $channel->name }}</a>
    </div>
    <form id="upload-form" method="POST" action="{{ route('upload.store') }}" enctype="multipart/form-data"
          data-video="{{ $limits['video'] }}" data-image="{{ $limits['thumbnail'] }}" data-total="{{ $limits['request'] }}" data-limit="{{ $sizeMessage }}">
        @csrf
        <input type="hidden" name="channel_id" value="{{ $channel->id }}">
        <dialog id="upload-modal" aria-labelledby="pick-title">
            <div class="section-heading">
                <h2 id="pick-title">Upload your video</h2>
                <button type="button" class="icon-btn" data-close aria-label="Close file picker"><x-icon name="close"/></button>
            </div>
            @if(config('media.ephemeral'))
                <p class="alert alert-warning">Storage is temporary. Keep your originals. Videos and images can disappear when this server sleeps or restarts.</p>
            @endif
            <div class="dropzone" id="dropzone">
                <x-icon name="upload"/>
                <strong>Drag and drop your video here</strong>
                <span>MP4, WebM or MOV</span>
                <button type="button" class="btn btn-danger" data-pick>Select file</button>
                <input type="file" id="video" name="video" accept=".mp4,.webm,.mov" hidden>
            </div>
            <p class="muted">{{ $sizeMessage }}</p>
            <div id="pick-error" role="alert"></div>
        </dialog>
        <div class="panel file-summary">
            <video id="local-preview" muted controls playsinline preload="metadata" hidden></video>
            <div><strong id="file-name">Choose a video</strong><div class="muted" id="file-size">{{ $sizeMessage }}</div></div>
            <button class="btn soft" type="button" id="change-video"><x-icon name="upload"/> Select file</button>
        </div>
        <div id="upload-error" class="alert alert-danger mt-3" role="alert" hidden></div>
        <nav class="tabs" aria-label="Upload steps">
            <button type="button" aria-controls="basic" aria-current="step">Basic info</button>
            <button type="button" aria-controls="seo">SEO</button>
            <button type="button" aria-controls="visibility">Visibility</button>
        </nav>
        <section class="panel fields" id="basic">
            <label>Video title<input name="title" maxlength="150" placeholder="Give your video a title" required value="{{ old('title') }}"></label>
            <label>Description<textarea name="description" maxlength="10000" rows="6" placeholder="Tell viewers what to expect">{{ old('description') }}</textarea></label>
        </section>
        <section class="panel fields" id="seo" hidden>
            <label>Category
                <select name="category" required>
                    <option value="">Choose a category</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->slug }}" @selected(old('category') === $category->slug)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Tags<input name="tags" maxlength="500" placeholder="Add tags separated by commas" value="{{ old('tags') }}"></label>
            <label>Thumbnail<input type="file" name="thumbnail" accept=".jpg,.jpeg,.png,.webp" data-preview="thumbnail-preview">
                <small>Choose a JPG, PNG or WebP, or leave this blank to use the first frame.</small>
            </label>
            <div id="thumbnail-preview"></div>
        </section>
        <section class="panel fields" id="visibility" hidden>
            <h2>Who can watch?</h2>
            <label>Visibility
                <select name="visibility" required>
                    @foreach(['private' => 'Private', 'unlisted' => 'Unlisted', 'public' => 'Public'] as $key => $label)
                        <option value="{{ $key }}" @selected(old('visibility', 'private') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <p id="audience" class="muted mb-0" aria-live="polite"></p>
        </section>
        <div class="progress-sticky">
            <button type="button" class="btn soft" id="prev" disabled>Back</button>
            <div>
                <div class="progress-label" role="status">Upload progress · 0%</div>
                <progress class="upload-progress" max="100" value="0" aria-label="Upload progress"></progress>
            </div>
            <button type="button" class="btn btn-danger" id="next">Next</button>
            <button type="submit" class="btn btn-danger" hidden>Upload</button>
        </div>
        <noscript>Enable JavaScript to choose a file and upload your video.</noscript>
    </form>
</div>
@endsection
