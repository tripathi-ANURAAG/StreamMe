@extends('layouts.app')
@section('title', 'Analytics')
@section('content')
<a class="back" href="{{ route('studio') }}"><x-icon name="back"/> Creator Studio</a>
<h1>Video analytics</h1>
<p class="muted">All time across your channels</p>
<section class="metrics">
    @foreach(['Total views' => number_format($totals->views), 'Watch time' => number_format($totals->seconds / 3600, 2).' hrs', 'Subscribers' => number_format($subscribers), 'Top country' => $country ?? 'Unknown'] as $label => $value)
        <div class="panel metric"><span>{{ $label }}</span><strong>{{ $value }}</strong></div>
    @endforeach
</section>
<x-week :week="$week"/>
@endsection
