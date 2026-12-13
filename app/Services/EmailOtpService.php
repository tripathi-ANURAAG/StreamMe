<?php

namespace App\Services;

use App\Models\EmailOtp;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class EmailOtpService
{
    public function __construct(private AccountMailer $mailer) {}

    private function key(string $email): string
    {
        return 'email-otp:'.hash('sha256', $email);
    }

    public function cooldown(string $email): int
    {
        $sent = EmailOtp::whereEmail($email)->value('created_at');

        return max(0, RateLimiter::availableIn($this->key($email)),
            $sent ? $sent->timestamp + EmailOtp::COOLDOWN - now()->timestamp : 0);
    }

    /** Return a challenge ID only to the browser that requested this message. */
    public function issue(?User $user, string $email, string $purpose): ?int
    {
        $key = $this->key($email);
        $lock = Cache::lock($key.':issuing', 120);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['email' => 'A code is already being sent. Please wait a moment.']);
        }
        try {
            if ($seconds = $this->cooldown($email)) {
                throw ValidationException::withMessages(['email' => "Please wait $seconds seconds before requesting another code."])->status(429);
            }
            // Give unknown addresses the same response and cooldown without sending email.
            if (! $user) {
                $this->mailer->ensureConfigured();
                RateLimiter::hit($key, EmailOtp::COOLDOWN);

                return null;
            }

            $code = (string) random_int(100000, 999999);
            $hash = Hash::make($code);
            $this->mailer->send($email, $purpose, $code);

            // A rejected delivery must leave the previous challenge usable.
            $id = DB::transaction(function () use ($user, $email, $hash, $purpose) {
                $owner = User::whereKey($user->id)->whereEmail($email)->lockForUpdate()->first();
                if (! $owner) {
                    throw ValidationException::withMessages(['email' => 'Account details changed. Please sign in again.']);
                }
                $owner->emailOtp()->delete();

                return $owner->emailOtp()->create([
                    'email' => $email, 'code_hash' => $hash, 'purpose' => $purpose,
                    'expires_at' => now()->addMinutes(EmailOtp::MINUTES),
                ])->id;
            }, 3);
            RateLimiter::hit($key, EmailOtp::COOLDOWN);

            return $id;
        } finally {
            $lock->release();
        }
    }

    public function consume(array $pending, string $code, Request $request): User
    {
        $result = DB::transaction(function () use ($pending, $code, $request) {
            $user = User::whereKey($pending['user_id'])->whereEmail($pending['email'])->lockForUpdate()->first();
            $otp = $user?->emailOtp()->whereKey($pending['id'])->where('purpose', $pending['purpose'])
                ->whereEmail($pending['email'])->lockForUpdate()->first();
            if (! $otp || $otp->expires_at->lte(now())) {
                return 'This code is missing or expired. Request a new code.';
            }
            if ($otp->attempts >= EmailOtp::MAX_ATTEMPTS) {
                return 'Too many incorrect attempts. Request a new code.';
            }
            if (! Hash::check($code, $otp->code_hash)) {
                $otp->increment('attempts');

                return $otp->attempts >= EmailOtp::MAX_ATTEMPTS
                    ? 'Too many incorrect attempts. Request a new code.' : 'Incorrect code. Check your email and try again.';
            }
            if (! $request->user()) {
                SecondFactor::check($user, $request, 'factor');
            }
            $otp->delete();
            if (! $user->hasVerifiedEmail()) {
                $user->markEmailAsVerified();
            }

            return $user;
        }, 3);

        // Throw only after committing incorrect attempts.
        if (is_string($result)) {
            throw ValidationException::withMessages(['code' => $result]);
        }

        return $result;
    }
}
