<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Upload too large · StreamMe</title>
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
</head>
<body class="container py-5">
    <h1>Upload too large</h1>
    <p>{{ $message }}</p>
    <a href="{{ route('upload') }}" class="btn btn-danger">Try another file</a>
</body>
</html>
