@extends('layouts.app')
@section('title', 'Add channel')
@section('content')
<div class="editor" style="max-width:600px">
    <a href="{{ route('channels.index') }}" class="back"><x-icon name="back"/> Your channels</a>
    <form class="panel fields" method="POST" action="{{ route('channels.store') }}" enctype="multipart/form-data">
        @csrf
        <h1>Create your channel</h1>
        <div id="new-avatar" class="text-center"><x-icon name="user"/></div>
        <label>Channel avatar<input type="file" name="avatar" accept=".jpg,.jpeg,.png,.webp" data-preview="new-avatar"></label>
        <label>Channel name<input name="name" required maxlength="100" value="{{ old('name') }}"></label>
        <x-handle/>
        <label>Description<textarea name="description" rows="4" maxlength="1024">{{ old('description') }}</textarea></label>
        <button class="btn btn-danger">Create channel</button>
    </form>
</div>
@endsection
