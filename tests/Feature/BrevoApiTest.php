<?php

namespace Tests\Feature;

use App\Mail\StreamMeOtpMail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BrevoApiTest extends TestCase
{
    private const URL = 'https://api.brevo.com/v3/smtp/email';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        config([
            'services.brevo.key' => 'test-api-token',
            'mail.from.name' => 'StreamMe',
            'mail.mailers.smtp.password' => null,
        ]);
    }

    public static function flows(): array
    {
        return [
            ['signup', '/register', 'Verify your StreamMe email'],
            ['login', '/otp/login', 'Your StreamMe sign-in code'],
            ['reset', '/forgot-password', 'Reset your StreamMe password'],
        ];
    }

    #[DataProvider('flows')]
    public function test_code_sent_by_https_can_be_verified(string $purpose, string $path, string $subject): void
    {
        Http::fake([self::URL => Http::response(['messageId' => 'test-message'], 201)]);
        $data = ['email' => 'artist@example.test'];
        if ($purpose === 'signup') {
            $data += [
                'name' => 'Artist', 'handle' => '@artist', 'terms' => '1',
                'password' => 'TestPassword1!', 'password_confirmation' => 'TestPassword1!',
            ];
        } else {
            $this->creator('artist');
        }

        $this->post($path, $data)->assertRedirect($purpose === 'reset' ? '/forgot-password' : '/verify-otp');
        Mail::assertNothingSent();
        Http::assertSentCount(1);
        [$request] = Http::recorded()->sole();
        $this->assertSame('POST', $request->method());
        $this->assertSame(self::URL, $request->url());
        $this->assertTrue($request->hasHeader('api-key', 'test-api-token'));
        $this->assertSame(['email' => 'streamme@example.test', 'name' => 'StreamMe'], $request['sender']);
        $this->assertSame([['email' => $data['email']]], $request['to']);
        $this->assertSame($subject, $request['subject']);
        $this->assertSame(1, preg_match('/code is (\d{6})/', $request['textContent'], $match));
        $this->assertStringContainsString($match[1], $request['htmlContent']);

        if ($purpose === 'reset') {
            $this->post('/forgot-password/confirm', ['code' => $match[1]])->assertSessionHasNoErrors();
        } else {
            $this->post('/verify-otp', ['code' => $match[1]])->assertRedirect('/');
            $this->assertAuthenticated();
        }
    }

    public static function failures(): array
    {
        return [[401], [429], [200], [null]];
    }

    #[DataProvider('failures')]
    public function test_unconfirmed_delivery_does_not_issue_a_code_or_retry_by_smtp(?int $status): void
    {
        Http::fake([self::URL => $status === null
            ? Http::failedConnection()
            : Http::response(['message' => 'private-provider-details'], $status)]);
        $user = $this->creator('artist');
        $this->postJson('/otp/login', ['email' => $user->email])
            ->assertUnprocessable()->assertJsonValidationErrors('email')
            ->assertDontSee('private-provider-details')->assertDontSee('test-api-token');
        $this->assertGuest();
        $this->assertDatabaseCount('email_otps', 0);
        Mail::assertNothingSent();
    }

    public function test_empty_key_uses_smtp_only(): void
    {
        Http::fake();
        config([
            'services.brevo.key' => '',
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.example.test',
            'mail.mailers.smtp.username' => 'test-sender',
            'mail.mailers.smtp.password' => 'test-password',
        ]);
        $user = $this->creator('artist');
        $this->post('/otp/login', ['email' => $user->email])->assertRedirect('/verify-otp');
        Mail::assertSent(StreamMeOtpMail::class, fn ($mail) => $mail->hasTo($user->email));
        Http::assertNothingSent();
    }
}
