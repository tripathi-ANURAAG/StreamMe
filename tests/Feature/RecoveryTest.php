<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class RecoveryTest extends TestCase
{
    private function emailedCode(): string
    {
        $message = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame(1, preg_match('/code is (\d{6})/', $message->getTextBody(), $match));

        return $match[1];
    }

    public function test_password_reset_requires_a_confirmed_code_and_consumes_the_grant(): void
    {
        $user = $this->creator('artist');
        $password = ['password' => 'FreshPassword1!', 'password_confirmation' => 'FreshPassword1!'];
        $this->post('/forgot-password', ['email' => $user->email])->assertRedirect('/forgot-password');
        $code = $this->emailedCode();
        $this->postJson('/forgot-password/reset', $password)->assertUnprocessable();
        $this->post('/forgot-password', ['email' => $user->email])->assertRedirect();
        $this->post('/forgot-password/confirm', ['code' => $code])->assertRedirect();
        $this->postJson('/forgot-password/confirm', ['code' => $code])->assertUnprocessable();
        $this->post('/forgot-password/reset', $password)->assertRedirect('/login');
        $this->postJson('/forgot-password/reset', $password)->assertUnprocessable();
        $this->post('/login', ['email' => $user->email] + $password)->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_two_factor_login_accepts_each_recovery_code_only_once(): void
    {
        $user = $this->creator('artist');
        $credentials = ['email' => $user->email, 'password' => 'TestPassword1!'];
        $this->actingAs($user)->post('/profile/two-factor', ['current_password' => $credentials['password']])->assertRedirect();
        $code = (new Google2FA)->getCurrentOtp(session('enrollment.secret'));
        $this->put('/profile/two-factor', ['code' => $code])->assertRedirect();
        $recovery = session('backup')[0];
        $this->post('/logout');
        $this->postJson('/login', $credentials)->assertJsonValidationErrors('code');
        $this->assertGuest();
        $this->post('/login', $credentials + ['code' => $recovery])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');
        $this->postJson('/login', $credentials + ['code' => $recovery])->assertJsonValidationErrors('code');
        $this->assertGuest();
    }
}
