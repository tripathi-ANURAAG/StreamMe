<?php

namespace App\Services;

use App\Mail\StreamMeOtpMail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

class AccountMailer
{
    private function host(): string
    {
        return strtolower((string) config('mail.mailers.smtp.host'));
    }

    private function deliveryError(string $reason): ValidationException
    {
        return ValidationException::withMessages([
            'email' => app()->isLocal()
                ? $reason
                : 'Email delivery is temporarily unavailable. Please contact the site administrator.',
        ]);
    }

    private function gmailError(string $reason): ValidationException
    {
        return $this->deliveryError($reason.' Set MAIL_PASSWORD in .env to a new 16-character Google App Password for the account in MAIL_USERNAME. Then retry.');
    }

    public function ensureConfigured(): void
    {
        if (filled(config('services.brevo.key'))) {
            if (! filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL)) {
                throw $this->deliveryError('Set MAIL_FROM_ADDRESS to your verified Brevo sender.');
            }
            if (str_starts_with(config('services.brevo.key'), 'xsmtpsib-')) {
                throw $this->deliveryError('Set BREVO_API_KEY to a Brevo API key. An SMTP key cannot authenticate API requests.');
            }

            return;
        }

        if (app()->environment('testing') && config('mail.default') === 'array') {
            return;
        }
        $smtp = config('mail.mailers.smtp');
        if (config('mail.default') !== 'smtp' || ! in_array($smtp['scheme'], ['smtp', 'smtps'], true)
            || blank($smtp['host']) || blank($smtp['username']) || blank($smtp['password'])
            || ! filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages([
                'email' => 'Email delivery is not configured. Ask the site administrator to configure SMTP and the sender address, then retry.',
            ]);
        }
        if ($this->host() === 'smtp-relay.brevo.com'
            && (! filter_var($smtp['username'], FILTER_VALIDATE_EMAIL) || str_starts_with($smtp['password'], 'xkeysib-'))) {
            throw $this->deliveryError('Check Brevo under Settings → SMTP & API → SMTP. Copy Login to MAIL_USERNAME and the SMTP key to MAIL_PASSWORD. API keys cannot send SMTP mail.');
        }
        if ($this->host() === 'smtp.gmail.com' && strlen((string) $smtp['password']) !== 16) {
            throw $this->gmailError('The Gmail App Password has the wrong length.');
        }
    }

    public function send(string $email, string $purpose, string $code): void
    {
        $this->ensureConfigured();
        $message = new StreamMeOtpMail($code, $purpose);
        if (filled(config('services.brevo.key'))) {
            // Never retry over SMTP after an ambiguous API failure. It could send two codes.
            $this->sendViaBrevo($email, $message);

            return;
        }
        try {
            Mail::to($email)->send($message);
        } catch (Throwable $error) {
            // Transport messages may contain credentials, recipient details or message contents.
            $status = $error instanceof TransportExceptionInterface ? (int) $error->getCode() : 0;
            logger()->warning('Account email delivery failed', ['type' => $error::class, 'smtp_status' => $status]);
            if ($this->host() === 'smtp-relay.brevo.com' && $status === 535) {
                throw $this->deliveryError('Brevo rejected the SMTP login. In Settings → SMTP & API → SMTP, copy Login to MAIL_USERNAME and the matching SMTP key to MAIL_PASSWORD. Keep the verified sender in MAIL_FROM_ADDRESS.');
            }
            if ($this->host() === 'smtp-relay.brevo.com' && $status === 525) {
                throw $this->deliveryError('Brevo blocked the server IP. Check the authorized IP addresses for this SMTP key.');
            }
            if ($this->host() === 'smtp.gmail.com' && in_array($status, [534, 535], true)) {
                throw $this->gmailError('Gmail rejected the sender sign-in.');
            }
            throw ValidationException::withMessages([
                'email' => 'We could not send the code. Try again shortly. If this continues, ask the site administrator to check the SMTP credentials and sender address.',
            ]);
        }
    }

    private function sendViaBrevo(string $email, StreamMeOtpMail $message): void
    {
        try {
            $content = $message->content();
            $data = ['otp' => $message->otp, 'purpose' => $message->purpose];
            $response = Http::withHeaders(['api-key' => config('services.brevo.key')])
                ->acceptJson()->asJson()->withoutRedirecting()->connectTimeout(4)->timeout(10)
                ->post('https://api.brevo.com/v3/smtp/email', [
                    'sender' => ['email' => config('mail.from.address'), 'name' => config('mail.from.name')],
                    'to' => [['email' => $email]],
                    'subject' => $message->envelope()->subject,
                    'htmlContent' => view($content->view, $data)->render(),
                    'textContent' => view($content->text, $data)->render(),
                ]);
            $status = $response->status();
            if ($response->successful() && filled($response->json('messageId'))) {
                return;
            }
        } catch (Throwable $error) {
            // Request exceptions can contain headers, the recipient and the OTP.
            logger()->warning('Brevo request failed', ['type' => $error::class]);
            throw $this->deliveryError('Could not reach the Brevo email API. Check HTTPS connectivity and retry.');
        }

        logger()->warning('Brevo did not confirm delivery', ['http_status' => $status]);
        throw $this->deliveryError(match ($status) {
            401, 403 => 'Brevo rejected the API request. Check BREVO_API_KEY and authorized IPs.',
            429 => 'Brevo rate limit reached. Please try again later.',
            default => 'Brevo did not accept the email. Check the verified sender and transactional email logs.',
        });
    }
}
