@extends('layouts.app')
@section('title', 'Channel settings')
@section('content')
<div class="editor">
    <div class="section-heading">
        <h1>Channel settings</h1>
        <div class="actions"><a class="btn soft" href="{{ route('channels.index') }}">My channels</a>
            <a class="btn soft" href="{{ route('channel.show', $channel->handle) }}">View channel</a></div>
    </div>
    @if($channels->count() > 1)
        <form class="switcher" action="{{ route('settings.select') }}" method="POST">
            @csrf @method('PUT')
            <label for="active">Active channel</label>
            <select id="active" name="channel_id" class="form-select">
                @foreach($channels as $option)<option value="{{ $option->id }}" @selected($option->is($channel))>{{ $option->name }}</option>@endforeach
            </select>
            <button class="btn soft">Switch</button>
        </form>
    @endif
    <form class="panel fields" method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data">
        @csrf @method('PATCH')
        <input type="hidden" name="channel_id" value="{{ $channel->id }}">
        <div class="settings-art">
            <div class="cover" id="banner-preview">@if(\App\Support\Media::available($channel->cover))<img alt="Current banner" src="{{ $channel->imageUrl('banner') }}">@endif</div>
            <div id="avatar-preview"><x-avatar :channel="$channel" :size="96"/></div>
        </div>
        <div class="field-pair">
            <label>Avatar image<input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" data-preview="avatar-preview"></label>
            <label>Banner image<input type="file" name="banner" accept="image/jpeg,image/png,image/webp" data-preview="banner-preview"></label>
        </div>
        <small>JPG, PNG or WebP, up to 5 MB each. Choose a square avatar and a wide banner.</small>
        <label>Your name<input name="name" value="{{ old('name', auth()->user()->name) }}" maxlength="100" required></label>
        <label>Channel name<input name="channel_name" value="{{ old('channel_name', $channel->name) }}" maxlength="100" required></label>
        <x-handle :value="$channel->handle"/>
        <label>Bio<textarea name="bio" rows="4" maxlength="1024" placeholder="Tell viewers about your channel">{{ old('bio', $channel->description) }}</textarea></label>
        <label>Channel tags<input name="tags" maxlength="500" value="{{ old('tags', implode(', ', $channel->tags ?? [])) }}"><small>Separate tags with commas.</small></label>
        <label>Country of residence
            <select name="country_id">
                <option value="">Unspecified</option>
                @foreach($countries as $country)
                    <option value="{{ $country->id }}" @selected(old('country_id', $channel->country_id) == $country->id)>{{ $country->country }}</option>
                @endforeach
            </select>
        </label>
        <button class="btn btn-danger">Save changes</button>
    </form>
</div>
@endsection
