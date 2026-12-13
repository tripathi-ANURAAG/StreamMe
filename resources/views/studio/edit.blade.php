@extends('layouts.app')
@section('title', 'Edit video')
@section('content')
    <div class="editor">
        <a href="{{ route('studio') }}" class="back"><x-icon name="back"/> Creator Studio</a>
        <h1>Edit video</h1>
        <form class="panel fields" action="{{ route('studio.videos.update', $video) }}" method="POST" enctype="multipart/form-data">
            @csrf @method('PATCH')
            <label>Title<input name="title" value="{{ old('title', $video->title) }}" maxlength="150" required></label>
            <label>Description<textarea name="description" maxlength="10000" rows="5">{{ old('description', $video->description) }}</textarea></label>
            <div class="field-pair">
                <label>Category
                    <select name="category" required>
                        @foreach($categories as $category)
                            <option value="{{ $category->slug }}" @selected(old('category', $video->category) === $category->slug)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Visibility
                    <select name="visibility" required>
                        @foreach(['public', 'unlisted', 'private'] as $visibility)
                            <option value="{{ $visibility }}" @selected(old('visibility', $video->visibility) === $visibility)>{{ ucfirst($visibility) }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label>Tags<input name="tags" maxlength="500" placeholder="Comma-separated tags" value="{{ old('tags', implode(', ', $video->tags ?? [])) }}"></label>
            <div id="thumbnail-preview">
                @if($video->thumbnail_path)<img alt="Current thumbnail" src="{{ $video->thumbnailUrl() }}">@endif
            </div>
            <label>Thumbnail<input type="file" name="thumbnail" accept="image/jpeg,image/png,image/webp" data-preview="thumbnail-preview">
                <small>JPG, PNG or WebP up to 5 MB. A 16:9 image works best.</small>
            </label>
            <div class="actions"><button class="btn btn-danger">Save changes</button><a href="{{ route('studio') }}" class="btn soft">Cancel</a></div>
        </form>
    </div>
@endsection
