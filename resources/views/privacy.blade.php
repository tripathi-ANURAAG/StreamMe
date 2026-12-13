@extends('layouts.app')
@section('title', 'Privacy')
@section('content')
<article class="panel editor">
    <h1>Privacy policy</h1>
    <p>StreamMe stores account and channel details, uploads, comments, subscriptions, reactions, playlists and viewing activity. Signed-in users can see your channel profile, public uploads, public playlists and comments. Signed-in users with an unlisted video link can watch it.</p>
    <p>Session cookies keep you signed in. Your browser stores theme, sidebar and autoplay preferences. Clearing watch history removes your personal history list. Playback events remain for creator analytics.</p>
    <p>Your browser remembers up to ten recent searches. When you sign in, searches you make also sync to your account. Choose Remove beside a search to delete it.</p>
    <p>Downloads stay in this browser. Signing out hides them. On a shared device, delete saved videos from Downloads or clear site data before leaving. Open Downloads online at least every 29 days to refresh access.</p>
    <p>We send one-time codes to your account email for verification, sign-in and password recovery. Each code expires after ten minutes. Never share it with anyone.</p>
    <a class="btn soft" href="{{ route('terms') }}">Terms</a>
</article>
@endsection
