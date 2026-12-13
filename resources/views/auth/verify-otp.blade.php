@extends('layouts.auth')
@section('title', 'Verify email')
@section('content')
<section class="panel auth-panel">
    <x-brand/>
    <h1>Verify your email</h1>
    <p class="mt-0 mb-4">{{ $sent ? 'Enter the six-digit code sent to' : 'Request a six-digit code for' }} <strong>{{ $email }}</strong>.</p>
    @if($sent)
        <form class="fields" id="verify-code" action="{{ route('otp.verify') }}" method="POST">
            @csrf
            <label id="single-code">Six-digit code<input required name="code" type="text" pattern="[0-9]{6}" inputmode="numeric" maxlength="6" autocomplete="one-time-code"></label>
            <div class="otp-digits" role="group" aria-label="Six-digit code" hidden>
                @foreach(range(1, 6) as $position)
                    <input type="text" inputmode="numeric" pattern="[0-9]" autocomplete="{{ $position === 1 ? 'one-time-code' : 'off' }}"
                           aria-label="Digit {{ $position }} of 6" maxlength="6">
                @endforeach
            </div>
            <small class="text-center">Use the latest code within 10 minutes.</small>
            @if($login && auth()->guest())
                <details @if($errors->has('factor')) open @endif>
                    <summary>Use two-factor authentication</summary>
                    <label class="mt-2">Authenticator or recovery code<input name="factor" maxlength="12" autocomplete="off"></label>
                </details>
            @endif
            <button class="btn btn-danger">Verify Email</button>
        </form>
    @endif
    <form class="mt-3" action="{{ route('otp.resend') }}" method="POST">
        @csrf
        <button class="btn soft" data-cooldown="{{ $cooldown }}">{{ $sent ? 'Resend Code' : 'Send Code' }}<span></span></button>
    </form>
    @guest
        <p><a href="{{ route('login') }}">Use another email</a></p>
    @else
        <p><a href="{{ route('profile') }}">Back to profile</a></p>
    @endguest
</section>
@endsection
