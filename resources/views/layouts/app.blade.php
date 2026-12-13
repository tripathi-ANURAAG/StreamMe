<!doctype html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="streamme-account" content="{{ auth()->user()?->browserKey() }}">
    <title>@yield('title', 'Home') · StreamMe</title>
    <link rel="icon" href="{{ asset('assets/mark.svg') }}">
    <script src="{{ asset('assets/js/theme.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/streamme.css') }}">
    <script defer src="{{ asset('assets/js/bootstrap.bundle.min.js') }}"></script>
    <script defer src="{{ asset('assets/js/streamme.js') }}"></script>
    <script defer src="{{ asset('assets/js/search.js') }}"></script>
    @stack('scripts')
</head>
<body>
    @include('partials.splash-loader')
    <a class="visually-hidden-focusable" href="#content">Skip to content</a>
    <x-navbar />
    <x-sidebar />
    <button id="drawer-shade" aria-label="Close menu" tabindex="-1"></button>
    <main id="content" tabindex="-1">
        @if(auth()->check() && !auth()->user()->email_verified_at && !request()->routeIs('verification.*'))
            <div class="alert alert-info"><a class="alert-link" href="{{ route('verification.notice') }}">Verify your email address</a> to upload, comment, react or subscribe.</div>
        @endif
        @if(session('status'))
            <div class="alert alert-success alert-dismissible" role="status" aria-live="polite">
                {{ session('status') }} <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Dismiss"></button>
            </div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif
        @yield('content')
    </main>
</body>
</html>
