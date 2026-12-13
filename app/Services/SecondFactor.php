<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

class SecondFactor
{
    public static function check(User $user, Request $request, string $field): void
    {
        if (! $user->two_factor_confirmed_at) {
            return;
        }
        $request->validate([$field => 'required|string|max:12'], [
            $field.'.required' => 'Enter your authenticator or recovery code.',
        ]);
        $code = $request->input($field);
        $valid = DB::transaction(function () use ($user, $code) {
            $account = User::lockForUpdate()->findOrFail($user->id);
            if (preg_match('/^[0-9]{6}$/', $code)) {
                return (new Google2FA)->verifyKey($account->two_factor_secret, $code, 1)
                    && Cache::add('otp:'.$user->id.':'.hash('sha256', $code), true, 100);
            }
            foreach ($account->recovery_codes ?? [] as $key => $hash) {
                if (Hash::check($code, $hash)) {
                    $account->recovery_codes = collect($account->recovery_codes)->except($key)->values()->all();
                    $account->save();

                    return true;
                }
            }

            return false;
        });

        if (! $valid) {
            throw ValidationException::withMessages([$field => 'Invalid or already used authenticator or recovery code.']);
        }
    }
}
