<?php

namespace App\Http\Controllers;

use App\Models\PasswordResetCode;
use App\Models\User;
use App\Services\AccountMailer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CodeController
{
    private function issue(User $user): void
    {
        $key = 'reset:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return;
        }
        $code = (string) random_int(100000, 999999);
        app(AccountMailer::class)->send($user->email, 'reset', $code);
        RateLimiter::hit($key, 60);
        $user->passwordResetCode()->updateOrCreate([], [
            'code_hash' => Hash::make($code), 'expires_at' => now()->addMinutes(10),
            'sent_at' => now(), 'attempts' => 0, 'grant_hash' => null,
        ]);
    }

    private function check(User $user, string $code): string
    {
        $grant = DB::transaction(function () use ($user, $code) {
            $record = $user->passwordResetCode()->lockForUpdate()->first();
            if (! $record?->code_hash || $record->expires_at->lte(now()) || $record->attempts >= 5) {
                return null;
            }
            if (! Hash::check($code, $record->code_hash)) {
                $record->increment('attempts');

                return null;
            }

            $grant = Str::random(64);
            $record->update(['code_hash' => null, 'grant_hash' => hash('sha256', $grant)]);

            return $grant;
        });
        if (! $grant) {
            throw ValidationException::withMessages(['code' => 'Invalid or expired code. Request another code and retry.']);
        }

        return $grant;
    }

    public function forgot(Request $request)
    {
        $request->validate(['email' => 'required|string|email|max:254']);
        $user = User::whereEmail(Str::lower($request->email))->first();
        $request->session()->forget('reset');
        if ($user) {
            $this->issue($user);
        } else {
            app(AccountMailer::class)->ensureConfigured();
        }
        $request->session()->put('reset.id', $user?->id ?? 0);

        return to_route('password.request')->with('status', 'If that account exists, check your email for a six-digit code.');
    }

    public function confirm(Request $request)
    {
        $request->validate(['code' => 'required|string|digits:6']);
        $user = User::find($request->session()->get('reset.id'));
        if (! $user) {
            throw ValidationException::withMessages(['code' => 'Invalid or expired code. Request another code and retry.']);
        }
        $request->session()->put('reset.grant', $this->check($user, $request->code));

        return to_route('password.request');
    }

    public function reset(Request $request)
    {
        $request->validate(['password' => 'required|string|min:8|max:72|confirmed']);
        DB::transaction(function () use ($request) {
            $session = $request->session();
            $record = PasswordResetCode::lockForUpdate()->find($session->get('reset.id'));
            if (! $record?->grant_hash || $record->expires_at->isPast() ||
                ! hash_equals($record->grant_hash, hash('sha256', $session->get('reset.grant', '')))) {
                $session->forget('reset');
                throw ValidationException::withMessages(['code' => 'Request a new password reset code.']);
            }
            $user = $record->user()->firstOrFail();
            $user->emailOtp()->delete();
            $user->forceFill(['password' => $request->password, 'remember_token' => Str::random(60)])->save();
            $record->delete();
        });
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login')->with('status', 'Password updated. Log in to continue.');
    }

    public function restart(Request $request)
    {
        $request->session()->forget('reset');

        return to_route('password.request');
    }
}
