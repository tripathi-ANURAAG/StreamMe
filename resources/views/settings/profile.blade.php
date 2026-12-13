@extends('layouts.app')
@section('title', 'Profile')
@section('content')
<div class="editor">
    <header class="panel section-heading">
        <div class="channel-link">
            <x-avatar :channel="$primary" :size="80"/>
            <div><h1>{{ $user->name }}</h1><span class="muted">{{ '@'.$user->handle }}</span></div>
        </div>
        <button class="btn soft" data-open="edit-profile"><x-icon name="edit"/> Edit profile</button>
    </header>
    <section class="panel mb-4">
        <h2>Account information</h2>
        <dl class="row mt-3 text-break">
            @foreach(['Username' => $user->username, 'Email' => $user->email, 'Date of birth' => $user->dob?->format('M j, Y'), 'Bio' => $user->bio] as $label => $value)
                <dt class="col-sm-4">{{ $label }}</dt><dd class="col-sm-8">{{ $value ?: 'Not set' }}</dd>
            @endforeach
        </dl>
        @if($user->email_verified_at)
            <span class="muted"><x-icon name="check"/> Verified email</span>
        @else
            <a class="btn soft" href="{{ route('verification.notice') }}">Verify email</a>
        @endif
    </section>
    <section class="panel">
        <div class="section-heading">
            <h2>Security settings</h2>
            <button class="btn soft" data-open="change-password">Change password</button>
        </div>
        <h3>Two-factor authentication</h3>
        @if(session('backup'))
            <div class="alert alert-success mt-3">
                Save these one-use recovery codes now. They will only appear once.
                <div class="field-pair mt-2">@foreach(session('backup') as $code)<code>{{ $code }}</code>@endforeach</div>
            </div>
        @endif
        @if($user->two_factor_confirmed_at)
            <p>Your account uses an authenticator app.</p>
            <form class="fields" method="POST" action="{{ route('factor.disable') }}">
                @csrf @method('DELETE')
                <x-current-password/>
                <button class="btn soft">Disable two-factor authentication</button>
            </form>
        @elseif(session('enrollment'))
            <p>Add this setup key to your authenticator app for StreamMe and enter the code it generates.</p>
            <p><code class="text-break">{{ session('enrollment.secret') }}</code></p>
            <form class="fields" method="POST" action="{{ route('factor.enable') }}">
                @csrf <x-code/>
                <button class="btn btn-danger">Confirm and enable</button>
            </form>
        @else
            <p class="muted">Require a code from your authenticator app when you sign in.</p>
            <form class="fields" method="POST" action="{{ route('factor.setup') }}">
                @csrf <x-current-password/>
                <button class="btn soft">Set up two-factor authentication</button>
            </form>
        @endif
    </section>
    <dialog id="edit-profile" aria-labelledby="edit-title">
        <div class="section-heading"><h2 id="edit-title">Edit profile</h2><button class="icon-btn" data-dismiss aria-label="Close"><x-icon name="close"/></button></div>
        <form class="fields" method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data">
            @csrf @method('PATCH')
            <div id="profile-avatar"><x-avatar :channel="$primary" :size="88"/></div>
            <label>Profile picture<input name="avatar" type="file" accept=".jpg,.jpeg,.png,.webp" data-preview="profile-avatar"></label>
            <small>Your profile picture and bio also appear on your primary channel.</small>
            <label>Name<input name="name" maxlength="100" required value="{{ old('name', $user->name) }}"></label>
            <label>Username<input name="username" maxlength="50" value="{{ old('username', $user->username) }}"></label>
            <label>Email<input name="email" type="email" required value="{{ old('email', $user->email) }}"></label>
            <label>Date of birth<input name="dob" type="date" value="{{ old('dob', $user->dob?->toDateString()) }}"></label>
            <label>Bio<textarea name="bio" maxlength="1024">{{ old('bio', $user->bio) }}</textarea></label>
            <input type="hidden" name="notify_uploads" value="0">
            <label class="consent"><input type="checkbox" name="notify_uploads" value="1" @checked($user->notify_uploads)> Notify me about new uploads</label>
            <label>Current password to change email<input type="password" name="current_password" autocomplete="current-password"></label>
            <button class="btn btn-danger">Save changes</button>
        </form>
    </dialog>
    <dialog id="change-password" aria-labelledby="password-title">
        <div class="section-heading"><h2 id="password-title">Change password</h2><button class="icon-btn" data-dismiss aria-label="Close"><x-icon name="close"/></button></div>
        <form class="fields" action="{{ route('profile.password') }}" method="POST">
            @csrf @method('PUT')
            <x-current-password/>
            <x-password-fields/>
            <button class="btn btn-danger">Update password</button>
        </form>
    </dialog>
</div>
@endsection
