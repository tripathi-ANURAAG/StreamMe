@extends('layouts.auth')
@section('title', 'Sign in')
@section('content')
    @php($password = old('mode', request('mode')) === 'password' || $errors->has('code'))
    <section class="panel auth-panel">
        <x-brand/>
        <h1>Sign in to StreamMe</h1>
        <nav class="sign-in-method" aria-label="Sign-in method">
            <a href="{{ route('login') }}" data-mode="otp" @unless($password) aria-current="page" @endunless>Email OTP</a>
            <a href="{{ route('login', ['mode' => 'password']) }}" data-mode="password" @if($password) aria-current="page" @endif>Password</a>
        </nav>
        <form id="sign-in" data-otp-entry class="fields" action="{{ route($password ? 'login' : 'otp.login') }}" method="POST"
              data-otp="{{ route('otp.login') }}" data-password="{{ route('login') }}">
            @csrf
            <input type="hidden" name="mode" value="{{ $password ? 'password' : 'otp' }}">
            <label>Email address<input type="email" name="email" maxlength="254" value="{{ old('email') }}" required autocomplete="username"></label>
            <small id="otp-help" @if($password) hidden @endif>Use your registered email to receive a six-digit code.</small>
            <fieldset class="fields" id="password-fields" @unless($password) hidden disabled @endunless>
                <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
                <div class="password-options">
                    <label class="consent"><input type="checkbox" name="remember" value="1" @checked(old('remember'))> Remember me</label>
                    <a href="{{ route('password.request') }}">Forgot password?</a>
                </div>
                <details @if($errors->has('code')) open @endif>
                    <summary>Use two-factor authentication</summary>
                    <label class="mt-2">Authenticator or recovery code<input name="code" maxlength="12" autocomplete="one-time-code"></label>
                </details>
            </fieldset>
            <button class="btn btn-danger">{{ $password ? 'Sign in' : 'Send code' }}</button>
        </form>
        <p>New to StreamMe? <a href="{{ route('register') }}">Create an account</a></p>
    </section>
@endsection
