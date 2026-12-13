@extends('layouts.auth')
@section('title', 'Forgot password')
@section('content')
<section class="panel auth-panel">
    <x-brand/>
    @if(session()->has('reset.grant'))
        <h1>Set a new password</h1>
        <form class="fields" method="POST" action="{{ route('password.reset') }}">
            @csrf
            <x-password-fields/>
            <button class="btn btn-danger">Reset password</button>
        </form>
    @elseif(session()->has('reset.id'))
        <h1>Enter verification code</h1>
        <form class="fields" method="POST" action="{{ route('password.confirm') }}">
            @csrf
            <x-code/>
            <button class="btn btn-danger">Verify code</button>
        </form>
    @else
        <h1>Forgot password?</h1>
        <p class="mb-3">Enter your email to receive a reset code.</p>
        <form class="fields" method="POST" action="{{ route('password.email') }}">
            @csrf
            <label>Email address<input name="email" type="email" required maxlength="254" value="{{ old('email') }}" autocomplete="email"></label>
            <button class="btn btn-danger">Send code</button>
        </form>
    @endif
    @if(session()->has('reset.id'))
        <form action="{{ route('password.restart') }}" method="POST" class="mt-3">@csrf<button class="btn soft">Start over</button></form>
    @endif
    <p><a href="{{ route('login') }}">Back to login</a></p>
</section>
@endsection
