<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · StreamMe</title>
    <link rel="icon" href="{{ asset('assets/mark.svg') }}">
    <script src="{{ asset('assets/js/theme.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/streamme.css') }}">
    <script defer src="{{ asset('assets/js/auth.js') }}"></script>
</head>
<body class="auth-page" @guest data-signed-out @endguest>
    @include('partials.splash-loader')
    <main>
        @if($errors->any())
            <div class="alert alert-danger" role="alert">
                @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @elseif(session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @yield('content')
    </main>
</body>
</html>
