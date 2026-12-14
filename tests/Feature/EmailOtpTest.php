<?php

namespace Tests\Feature;

use App\Mail\StreamMeOtpMail;
use App\Models\EmailOtp;
use App\Models\User;
use App\Services\AccountMailer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class EmailOtpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function start(User $user): string
    {
        $this->post('/otp/login', ['email' => strtoupper($user->email)])->assertRedirect('/verify-otp');
        $this->assertGuest();
        Mail::assertSent(StreamMeOtpMail::class, fn ($mail) => $mail->hasTo($user->email) && $mail->purpose === 'login');

        return Mail::sent(StreamMeOtpMail::class)->last()->otp;
    }

    public function test_guest_entry_and_deep_links_require_a_session(): void
    {
        $video = $this->video($this->creator('artist'));
        foreach (['/', '/search?q=music', '/channel/artist', "/watch/$video->public_id",
            "/video-media/$video->public_id/video", '/upload', '/studio', '/downloads'] as $path) {
            $this->get($path)->assertRedirect('/login');
        }
        $this->get('/login')->assertOk()->assertSee('Email OTP')->assertSee('Remember me');
        $this->get('/register')->assertOk();
        $this->get('/verify-otp')->assertRedirect('/login');
        $this->post('/otp/resend')->assertRedirect('/login');
        Mail::assertNothingSent();
    }

    public function test_passwordless_code_is_bound_to_the_request_and_single_use(): void
    {
        $user = $this->creator('user');
        $code = $this->start($user);
        $pending = session('otp');
        $this->get('/verify-otp')->assertOk()->assertSee('Verify Email')->assertSee('Resend Code');
        $this->assertTrue(Hash::check($code, EmailOtp::sole()->code_hash));
        $this->assertTrue(EmailOtp::sole()->expires_at->equalTo(EmailOtp::sole()->created_at->addMinutes(10)));
        $this->flushSession();
        $this->post('/verify-otp', ['code' => $code, 'email' => $user->email])->assertRedirect('/login');
        $this->assertGuest();
        $this->withSession(['otp' => $pending])->post('/verify-otp', ['code' => $code])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('email_otps', 0);
        $this->post('/logout')->assertRedirect('/login');
        $this->withSession(['otp' => $pending])->postJson('/verify-otp', ['code' => $code])->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_deferred_login_shows_inputs_before_mail_and_reuses_the_same_browser_challenge(): void
    {
        $user = $this->creator('artist');
        $data = ['email' => $user->email, 'defer_otp' => '1'];
        $this->post('/otp/login', $data)->assertRedirect('/verify-otp');
        $this->get('/verify-otp')->assertOk()->assertSee('data-send-otp')->assertSee('verify-code');
        Mail::assertNothingSent();
        $this->postJson('/otp/resend')->assertOk()->assertJsonStructure(['cooldown']);
        $code = Mail::sent(StreamMeOtpMail::class)->sole()->otp;
        $this->travel(14)->seconds();
        $this->post('/otp/login', $data)->assertRedirect('/verify-otp');
        $this->get('/verify-otp')->assertSee('verify-code')->assertDontSee('data-send-otp');
        $this->post('/verify-otp', compact('code'))->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        Mail::assertSentCount(1);
    }

    public function test_deferred_delivery_failure_allows_retry_and_another_session_cannot_reuse_the_code(): void
    {
        $user = $this->creator('viewer');
        $data = ['email' => $user->email, 'defer_otp' => '1'];
        $this->post('/otp/login', $data)->assertRedirect('/verify-otp');
        $this->get('/verify-otp')->assertSee('delivery-status');
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.password' => '']);
        $this->postJson('/otp/resend')->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('email_otps', 0);
        config(['mail.default' => 'array']);
        $this->post('/otp/resend')->assertRedirect('/verify-otp');
        $code = Mail::sent(StreamMeOtpMail::class)->sole()->otp;
        $this->flushSession();
        $this->post('/otp/login', $data)->assertRedirect('/verify-otp');
        $this->get('/verify-otp')->assertSee('browser where you requested it')->assertDontSee('delivery-status');
        $this->postJson('/verify-otp', compact('code'))->assertUnprocessable();
        $this->assertGuest();
        Mail::assertSentCount(1);
    }

    public function test_resend_is_throttled_across_entry_points_and_replaces_the_old_challenge(): void
    {
        $user = $this->creator('user');
        $this->start($user);
        $original = session('otp');
        $this->travel(59)->seconds();
        $this->post('/otp/resend')->assertSessionHasErrors('email');
        $this->postJson('/otp/resend')->assertTooManyRequests();
        $this->post('/otp/login', ['email' => $user->email])->assertSessionHasErrors('email');
        Mail::assertSentCount(1);
        $this->travel(2)->seconds();
        $this->post('/otp/resend')->assertRedirect('/verify-otp');
        Mail::assertSentCount(2);
        $new = session('otp');
        $this->assertNotSame($original['id'], $new['id']);
        $this->assertDatabaseCount('email_otps', 1);
        $code = Mail::sent(StreamMeOtpMail::class)->last()->otp;
        $this->withSession(['otp' => $original])->postJson('/verify-otp', ['code' => $code])->assertUnprocessable();
        $this->withSession(['otp' => $new])->post('/verify-otp', ['code' => $code])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_codes_lock_the_challenge_after_five_attempts(): void
    {
        $code = $this->start($this->creator('user'));
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/verify-otp', ['code' => '000000'])->assertUnprocessable()->assertJsonValidationErrors('code');
            $this->assertSame($i, EmailOtp::sole()->attempts);
        }
        $this->postJson('/verify-otp', ['code' => $code])->assertUnprocessable()->assertSee('Too many');
        $this->assertGuest();
    }

    public function test_a_failed_resend_does_not_destroy_the_previous_code_or_expose_transport_details(): void
    {
        $user = $this->creator('member');
        $code = $this->start($user);
        $this->travel(61)->seconds();
        $mailer = \Mockery::mock();
        $mailer->shouldReceive('to')->with($user->email)->once()->andReturnSelf();
        $mailer->shouldReceive('send')->once()->andThrow(new \RuntimeException('Sensitive provider response'));
        Mail::swap($mailer);
        $this->post('/otp/resend')->assertRedirect('/verify-otp')->assertSessionHasErrors('email');
        $this->get('/verify-otp')->assertOk()->assertSee('SMTP credentials')->assertDontSee('Sensitive provider response');
        $this->assertTrue(Hash::check($code, EmailOtp::sole()->code_hash));
        $this->post('/verify-otp', compact('code'))->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_email_changes_revoke_existing_sign_in_codes_and_require_reverification(): void
    {
        $user = $this->creator('member');
        $this->start($user);
        $this->actingAs($user)->patch('/profile', [
            'email' => 'changed@example.test', 'name' => $user->name,
            'notify_uploads' => true, 'current_password' => 'TestPassword1!',
        ])->assertRedirect('/profile');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertDatabaseCount('email_otps', 0);
        $this->get('/upload')->assertRedirect('/verify-otp');
        $this->get('/verify-otp')->assertSee('changed@example.test')->assertDontSee('member@example.test');
        $this->post('/otp/resend')->assertRedirect('/verify-otp');
        Mail::assertSent(StreamMeOtpMail::class, fn ($mail) => $mail->hasTo('changed@example.test'));
    }

    public function test_expired_codes_and_unknown_accounts_cannot_sign_in(): void
    {
        $code = $this->start($this->creator('user'));
        $this->travel(10)->minutes();
        $this->postJson('/verify-otp', ['code' => $code])->assertUnprocessable()->assertSee('expired');
        $this->post('/otp/login', ['email' => 'unknown@example.test'])->assertRedirect('/verify-otp');
        $this->postJson('/verify-otp', ['code' => $code])->assertUnprocessable();
        Mail::assertSentCount(1);
        $this->assertGuest();
    }

    public function test_unverified_password_login_defers_authentication_and_remember_cookie_until_verification(): void
    {
        $user = $this->creator('unverified');
        $user->forceFill(['email_verified_at' => null])->save();
        $cookie = Auth::guard()->getRecallerName();
        $this->post('/login', ['email' => $user->email, 'password' => 'TestPassword1!', 'remember' => '1'])
            ->assertRedirect('/verify-otp')->assertCookieMissing($cookie);
        $this->assertGuest();
        $code = Mail::sent(StreamMeOtpMail::class)->sole()->otp;
        $this->post('/verify-otp', compact('code'))->assertRedirect('/')->assertCookie($cookie);
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_a_remembered_login_can_be_revoked_and_logout_clears_session_state(): void
    {
        $user = $this->creator('member');
        $cookie = Auth::guard()->getRecallerName();
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'TestPassword1!', 'remember' => '1'])
            ->assertRedirect('/')->assertCookie($cookie);
        $this->withCookie($cookie, $response->getCookie($cookie)->getValue());
        $this->withCookie(config('session.cookie'), $response->getCookie(config('session.cookie'))->getValue());
        $this->assertAuthenticatedAs($user);
        $token = $user->fresh()->remember_token;
        $csrf = session()->token();
        $this->withSession(['guest_browse' => true, 'otp' => ['id' => 1]])
            ->post('/logout')->assertRedirect('/login')->assertSessionMissing('guest_browse')
            ->assertSessionMissing('otp')->assertCookieExpired($cookie);
        $this->assertGuest();
        $this->assertNotSame($token, $user->fresh()->remember_token);
        $this->assertNotSame($csrf, session()->token());
        $this->get('/')->assertRedirect('/login');
        Mail::assertNothingSent();
    }

    public function test_email_login_does_not_bypass_the_authenticator(): void
    {
        $user = $this->creator('artist');
        $factor = new Google2FA;
        $secret = $factor->generateSecretKey();
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_secret' => $secret])->save();
        $code = $this->start($user);
        $this->postJson('/verify-otp', compact('code'))->assertJsonValidationErrors('factor');
        $this->assertGuest();
        $this->post('/verify-otp', ['code' => $code, 'factor' => $factor->getCurrentOtp($secret)])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_unverified_session_cannot_upload_comment_react_or_subscribe(): void
    {
        $user = $this->creator('member');
        $video = $this->video($this->creator('host'));
        $user->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($user)->get('/upload')->assertRedirect('/verify-otp');
        $this->postJson('/upload')->assertForbidden();
        $this->postJson("/watch/$video->public_id/comments", ['body' => 'Comment'])->assertForbidden();
        $this->putJson("/watch/$video->public_id/reaction", ['is_like' => true])->assertForbidden();
        $this->putJson('/channel/host/subscribe')->assertForbidden();
        $this->get('/verify-otp')->assertOk()->assertSee('Send Code');
        $this->post('/otp/resend')->assertRedirect('/verify-otp');
        $code = Mail::sent(StreamMeOtpMail::class)->sole()->otp;
        $this->post('/verify-otp', compact('code'))->assertRedirect('/');
        $this->get('/upload')->assertOk();
    }

    public function test_missing_credentials_show_an_actionable_error_and_allow_retry(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.password' => '']);
        $this->creator('user');
        $this->post('/otp/login', ['email' => 'user@example.test'])->assertRedirect('/verify-otp')->assertSessionHasErrors('email');
        $this->get('/verify-otp')->assertOk()->assertSee('configure SMTP')->assertSee('Send Code');
        $this->assertGuest();
        $this->assertDatabaseCount('email_otps', 0);
        Mail::assertNothingSent();
        config(['mail.default' => 'array']);
        $this->post('/otp/resend')->assertRedirect('/verify-otp');
        Mail::assertSentCount(1);
    }

    public function test_invalid_gmail_password_is_caught_before_dispatch_and_a_retry_is_immediate(): void
    {
        $user = $this->creator('listener');
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.gmail.com',
            'mail.mailers.smtp.username' => 'sender@example.test',
            'mail.mailers.smtp.password' => 'too-long-to-be-an-app-password',
        ]);
        $this->post('/otp/login', ['email' => $user->email])->assertSessionHasErrors('email');
        $this->get('/verify-otp')->assertSee('Email delivery is temporarily unavailable')
            ->assertDontSee('MAIL_PASSWORD')->assertDontSee('sender@example.test');
        Mail::assertNothingSent();
        $this->assertDatabaseCount('email_otps', 0);
        config(['mail.mailers.smtp.password' => 'abcdefghijklmnop']);
        $this->post('/otp/resend')->assertRedirect('/verify-otp');
        Mail::assertSentCount(1);
    }

    public static function providerFailures(): array
    {
        return [
            'Gmail login' => ['smtp.gmail.com', 535, 'Gmail rejected the sender sign-in', 'Google App Password'],
            'Brevo login' => ['smtp-relay.brevo.com', 535, 'Brevo rejected the SMTP login', 'MAIL_USERNAME'],
            'Brevo IP restriction' => ['smtp-relay.brevo.com', 525, 'Brevo blocked the server IP', 'authorized IP'],
        ];
    }

    #[DataProvider('providerFailures')]
    public function test_smtp_rejection_reports_a_safe_local_diagnosis(string $host, int $status, string $reason, string $action): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => $host,
            'mail.mailers.smtp.username' => 'sender@example.test',
            'mail.mailers.smtp.password' => 'abcdefghijklmnop',
        ]);
        $mailer = \Mockery::mock();
        $mailer->shouldReceive('to')->once()->andReturnSelf();
        $mailer->shouldReceive('send')->once()->andThrow(new TransportException('Private provider details', $status));
        Mail::swap($mailer);
        $this->app->instance('env', 'local');
        try {
            app(AccountMailer::class)->send('member@example.test', 'login', '123456');
            $this->fail('Expected a delivery error.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($reason, $e->getMessage());
            $this->assertStringContainsString($action, $e->getMessage());
            $this->assertStringNotContainsString('abcdefghijklmnop', $e->getMessage());
            $this->assertStringNotContainsString('Private provider details', $e->getMessage());
            $this->assertStringNotContainsString('sender@example.test', $e->getMessage());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_brevo_rejects_an_api_key_then_accepts_smtp_settings_without_a_cooldown(): void
    {
        $user = $this->creator('listener');
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp-relay.brevo.com',
            'mail.mailers.smtp.username' => 'test@smtp-brevo.com',
            'mail.mailers.smtp.password' => 'xkeysib-fake-api-key',
            'mail.from.address' => 'sender@example.test',
        ]);
        $this->post('/otp/login', ['email' => $user->email])->assertSessionHasErrors('email');
        $this->get('/verify-otp')->assertDontSee('xkeysib-')->assertDontSee('MAIL_USERNAME');
        $this->assertDatabaseCount('email_otps', 0);
        Mail::assertNothingSent();
        config(['mail.mailers.smtp.password' => 'xsmtpsib-fake-smtp-key']);
        $this->post('/otp/resend')->assertRedirect('/verify-otp');
        $otp = Mail::sent(StreamMeOtpMail::class)->sole();
        $this->assertTrue($otp->hasTo($user->email));
        $this->post('/verify-otp', ['code' => $otp->otp])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }
}
