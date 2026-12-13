<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Media;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

class ProfileController
{
    public function edit(Request $request)
    {
        $user = $request->user();

        return view('settings.profile', ['user' => $user, 'primary' => $user->channels()->where('handle', $user->handle)->first()]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'username' => ['nullable', 'alpha_dash:ascii', 'max:50', Rule::unique('users')->ignore($user)],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:254', Rule::unique('users')->ignore($user)],
            'dob' => 'nullable|date_format:Y-m-d|before:today',
            'bio' => 'nullable|string|max:1024',
            'avatar' => Media::IMAGE,
            'current_password' => [Rule::requiredIf($request->email !== $user->email), 'nullable', 'current_password'],
            'notify_uploads' => 'required|boolean',
        ]);
        unset($data['avatar'], $data['current_password']);
        Media::replace($request->only('avatar'), function ($images) use ($user, $data) {
            $old = $user->avatar;
            if ($data['email'] !== $user->email) {
                $user->email_verified_at = null;
                $user->emailOtp()->delete();
                $user->remember_token = Str::random(60);
                $user->passwordResetCode()->delete();
            }
            $user->fill($data);
            $user->avatar = $images['avatar'] ?? $old;
            $user->save();
            $user->channels()->where('handle', $user->handle)->update(['image' => $user->avatar, 'description' => $user->bio]);

            return ['avatar' => $old];
        });

        return to_route('profile')->with('status', 'Profile updated.');
    }

    public function password(Request $request)
    {
        $request->validate(['current_password' => 'required|current_password', 'password' => 'required|string|min:8|max:72|confirmed']);
        DB::transaction(function () use ($request) {
            $request->user()->forceFill(['password' => $request->password, 'remember_token' => Str::random(60)])->save();
            $request->user()->passwordResetCode()->delete();
            $request->user()->emailOtp()->delete();
        });
        $request->session()->regenerate();

        return to_route('profile')->with('status', 'Password changed.');
    }

    public function setup(Request $request, Google2FA $otp)
    {
        $request->validate(['current_password' => 'required|current_password']);
        abort_if($request->user()->two_factor_confirmed_at, 409);
        $request->session()->put('enrollment', ['secret' => $otp->generateSecretKey(32), 'expires' => time() + 600]);

        return to_route('profile');
    }

    public function enable(Request $request, Google2FA $otp)
    {
        $request->validate(['code' => 'required|string|digits:6']);
        $pending = $request->session()->get('enrollment');
        if (! $pending || $pending['expires'] < time()) {
            $request->session()->forget('enrollment');

            throw ValidationException::withMessages(['code' => 'Start authenticator setup again.']);
        }
        if (! $otp->verifyKey($pending['secret'], $request->code, 1)) {
            throw ValidationException::withMessages(['code' => 'Invalid authenticator code.']);
        }
        $codes = collect(range(1, 6))->map(fn () => Str::random(12));
        $request->user()->forceFill([
            'two_factor_secret' => $pending['secret'], 'two_factor_confirmed_at' => now(),
            'recovery_codes' => $codes->map(fn ($value) => Hash::make($value))->all(),
        ])->save();
        $request->session()->forget('enrollment');

        return to_route('profile')->with('backup', $codes->all());
    }

    public function disable(Request $request)
    {
        $request->validate(['current_password' => 'required|current_password']);
        $request->user()->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'recovery_codes' => null])->save();
        $request->session()->forget('enrollment');

        return to_route('profile')->with('status', 'Two-factor authentication disabled.');
    }
}
