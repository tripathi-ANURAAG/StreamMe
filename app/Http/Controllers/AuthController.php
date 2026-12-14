<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EmailOtpService;
use App\Services\SecondFactor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController
{
    public function __construct(private EmailOtpService $otps) {}

    public function form(Request $request): View
    {
        $handle = $request->query('channel');
        $watch = $request->query('watch');
        if (is_string($watch) && Str::isUuid($watch)) {
            $request->session()->put('url.intended', route('watch', $watch));
        } elseif (is_string($handle) && preg_match('/^[a-z0-9_-]{1,100}$/', $handle)) {
            $request->session()->put('url.intended', route('channel.show', $handle));
        }

        return view('auth.login');
    }

    public function register(Request $request): RedirectResponse
    {
        $request->merge([
            'email' => is_string($request->email) ? Str::lower($request->email) : null,
            'handle' => is_string($request->handle) ? Str::lower(Str::chopStart($request->handle, '@')) : null,
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'username' => ['nullable', 'alpha_dash:ascii', 'max:50', 'unique:users'],
            'dob' => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'terms' => ['accepted'],
            'email' => ['bail', 'required', 'string', 'email', 'max:254', 'unique:users'],
            'channel_name' => ['nullable', 'string', 'max:100'],
            'handle' => ['required', 'regex:/^[a-z0-9_][a-z0-9_-]{2,39}$/', 'unique:channels', 'unique:users'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ]);

        try {
            $user = DB::transaction(function () use ($data) {
                $data['channel_name'] ??= $data['name'];
                unset($data['terms']);
                $user = User::create($data);
                $user->terms_accepted_at = now();
                $channel = $user->channels()->create([
                    'name' => $data['channel_name'], 'handle' => $data['handle'], 'slug' => $data['handle'],
                ]);
                $user->selectChannel($channel);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['handle' => 'That email or handle is already taken.']);
        }

        return $this->challenge($request, $user, $user->email, 'signup');
    }

    public function passwordless(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => 'required|string|email|max:254']);
        $email = Str::lower($data['email']);

        return $this->challenge($request, User::whereEmail($email)->first(), $email, 'login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['bail', 'required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string'],
        ]);
        $credentials['email'] = Str::lower($credentials['email']);
        if (! Auth::validate($credentials)) {
            throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
        }

        $user = Auth::getLastAttempted();
        if (! $user->hasVerifiedEmail()) {
            return $this->challenge($request, $user, $user->email, 'login', $request->boolean('remember'));
        }
        SecondFactor::check($user, $request, 'code');
        $this->signIn($request, $user, $request->boolean('remember'));

        return redirect()->intended(route('home'));
    }

    private function challenge(Request $request, ?User $user, string $email, string $purpose, bool $remember = false): RedirectResponse
    {
        $pending = $request->session()->get('otp');
        if (! $pending || $pending['email'] !== $email || $pending['user_id'] !== $user?->id) {
            $pending = ['email' => $email, 'user_id' => $user?->id, 'purpose' => $purpose, 'id' => null];
            $request->session()->regenerate();
        }
        $pending['remember'] = $remember;
        $request->session()->put('otp', $pending);

        // Render the inputs first. Only the browser that submitted the form starts delivery.
        if ($request->boolean('defer_otp')) {
            $notice = to_route('verification.notice');
            if ($this->otps->cooldown($email)) {
                return $notice;
            }

            return $notice->with('send_otp', true);
        }

        return $this->dispatchCode($request, $user, $pending);
    }

    private function dispatchCode(Request $request, ?User $user, array $pending): RedirectResponse|JsonResponse
    {
        try {
            $id = $this->otps->issue($user, $pending['email'], $pending['purpose']);
        } catch (ValidationException $error) {
            if ($request->expectsJson()) {
                throw $error;
            }
            return to_route('verification.notice')->withErrors($error->errors());
        }
        $request->session()->put('otp.id', $id);
        $request->session()->put('otp.sent', true);

        if ($request->routeIs('otp.resend') && $request->expectsJson()) {
            return response()->json(['cooldown' => $this->otps->cooldown($pending['email'])]);
        }

        return to_route('verification.notice')->with('status', $pending['purpose'] === 'signup'
            ? 'We sent a six-digit code to your email.'
            : 'If an account exists for this email, we sent a six-digit sign-in code.');
    }

    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get('otp');
        if ($user = $request->user()) {
            if ($user->hasVerifiedEmail()) {
                return null;
            }
            if (! $pending || $pending['user_id'] !== $user->id || $pending['email'] !== $user->email) {
                $pending = ['user_id' => $user->id, 'email' => $user->email, 'purpose' => 'signup', 'id' => null, 'remember' => false];
                $request->session()->put('otp', $pending);
            }
        }

        return $pending;
    }

    public function notice(Request $request)
    {
        if (! $pending = $this->pending($request)) {
            return to_route($request->user() ? 'home' : 'login');
        }

        return response()->view('auth.verify-otp', [
            'email' => $pending['email'],
            'sent' => $pending['sent'] ?? false,
            'login' => $pending['purpose'] === 'login',
            'cooldown' => $this->otps->cooldown($pending['email']),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function resend(Request $request): RedirectResponse|JsonResponse
    {
        if (! $pending = $this->pending($request)) {
            return to_route($request->user() ? 'home' : 'login');
        }
        $user = User::whereKey($pending['user_id'])->whereEmail($pending['email'])->first();

        return $this->dispatchCode($request, $user, $pending);
    }

    public function verify(Request $request): RedirectResponse
    {
        if (! $pending = $this->pending($request)) {
            return to_route($request->user() ? 'home' : 'login');
        }
        $request->validate(['code' => 'required|digits:6']);
        $user = $this->otps->consume($pending, (string) $request->code, $request);
        $this->signIn($request, $user, $pending['remember']);
        $request->session()->forget('url.intended');

        return to_route('home');
    }

    private function signIn(Request $request, User $user, bool $remember): void
    {
        Auth::login($user, $remember);
        $request->session()->forget(['reset', 'otp', 'guest_browse']);
        $request->session()->regenerate();
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }
}
