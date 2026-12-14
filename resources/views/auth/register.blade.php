@extends('layouts.auth')
@section('title', 'Register')
@section('content')
    <section class="panel auth-panel">
        <x-brand/>
        <h1>Create your account</h1>
        <form data-otp-entry class="fields" action="{{ route('register') }}" method="POST">
            @csrf
            <label>Your name<input name="name" maxlength="100" required autocomplete="name" value="{{ old('name') }}"></label>
            <label>Email address<input type="email" name="email" maxlength="254" required autocomplete="email" value="{{ old('email') }}"></label>
            <x-handle/>
            <details @if($errors->hasAny(['channel_name', 'username', 'dob'])) open @endif>
                <summary>Optional profile details</summary>
                <div class="fields mt-3">
                    <label>Channel name<input name="channel_name" maxlength="100" placeholder="Defaults to your name" value="{{ old('channel_name') }}"></label>
                    <label>Username<input name="username" maxlength="50" value="{{ old('username') }}" autocomplete="username"></label>
                    <label>Date of birth<input type="date" name="dob" value="{{ old('dob') }}" max="{{ today()->subDay()->toDateString() }}"></label>
                </div>
            </details>
            <label>Password<input type="password" name="password" minlength="8" maxlength="72" placeholder="At least 8 characters" required autocomplete="new-password"></label>
            <label>Confirm password<input type="password" name="password_confirmation" required autocomplete="new-password"></label>
            <label class="consent"><input type="checkbox" required name="terms" value="1" @checked(old('terms'))> I agree to the <a target="_blank" href="{{ route('terms') }}">Terms</a> and <a target="_blank" href="{{ route('privacy') }}">Privacy Policy</a></label>
            <button class="btn btn-danger">Create account</button>
        </form>
        <p>Already registered? <a href="{{ route('login') }}">Log in</a></p>
    </section>
@endsection
