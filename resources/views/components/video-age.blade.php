@props(['video'])
@php($date = $video->created_at)
<time datetime="{{ $date->toIso8601String() }}">{{ $date->gt(now()->subMinute()) ? 'Just now' : $date->diffForHumans() }}</time>
