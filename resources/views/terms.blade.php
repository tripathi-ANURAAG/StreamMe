@extends('layouts.app')
@section('title', 'Terms')
@section('content')
<article class="panel editor">
    <h1>StreamMe terms</h1>
    <p>Keep your login credentials private. Only upload videos, images and text you have permission to share. Respect other creators and viewers. Do not post spam, harassment or unlawful material.</p>
    <p>You retain ownership of your work. By uploading it, you allow StreamMe to process, store and display it according to your visibility settings.</p>
    <a class="btn soft" href="{{ route('privacy') }}">Privacy policy</a>
</article>
@endsection
