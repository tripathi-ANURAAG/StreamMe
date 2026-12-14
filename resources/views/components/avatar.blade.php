@props(['channel', 'size' => 38])
@if(\App\Support\Media::available($channel?->image))
    <img class="avatar" width="{{ $size }}" height="{{ $size }}" alt="" src="{{ $channel->imageUrl('avatar') }}">
@else
    <span class="avatar initials" style="--size: {{ $size }}px" aria-hidden="true">{{ mb_strtoupper(mb_substr($channel?->name ?? auth()->user()?->name ?? 'S', 0, 1)) }}</span>
@endif
