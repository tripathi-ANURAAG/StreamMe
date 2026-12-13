@extends('layouts.app')
@section('title', 'Downloads')
@push('scripts')
    <script defer src="{{ asset('assets/js/downloads.js') }}"></script>
@endpush
@section('content')
    @include('partials.download-library')
@endsection
