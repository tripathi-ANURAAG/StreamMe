<?php

namespace Tests\Feature;

use App\Mail\StreamMeOtpMail;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountTest extends TestCase
{
    public function test_registration_provisions_a_channel_and_login_persists_until_logout(): void
    {
        Mail::fake();
        $credentials = ['email' => 'Ada@Example.test', 'password' => 'TestPassword1!'];
        $this->post('/register', $credentials + [
            'name' => 'Ada', 'handle' => '@Piano', 'terms' => '1', 'password_confirmation' => $credentials['password'],
        ])->assertRedirect('/verify-otp');
        $user = User::sole();
        $this->assertGuest();
        $this->assertNull($user->email_verified_at);
        Mail::assertSent(StreamMeOtpMail::class, fn ($mail) => $mail->hasTo($user->email) && $mail->purpose === 'signup');
        $message = Mail::sent(StreamMeOtpMail::class)->sole();
        $this->assertMatchesRegularExpression('/^[1-9]\d{5}$/', $message->otp);
        $this->assertTrue(Hash::check($message->otp, $user->emailOtp->code_hash));
        $message->assertSeeInHtml($message->otp)->assertSeeInHtml('10 minutes');
        $session = session()->getId();
        $this->post('/verify-otp', ['code' => $message->otp])->assertRedirect('/');
        $this->assertNotSame($session, session()->getId());
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertDatabaseCount('email_otps', 0);
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check($credentials['password'], $user->password));
        $this->assertSame('ada@example.test', $user->email);
        $this->assertSame('piano', $user->activeChannel->handle);
        $this->assertNotNull($user->terms_accepted_at);
        $this->get('/studio')->assertOk();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->postJson('/login', ['password' => 'wrong'] + $credentials)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertGuest();
        $this->post('/login', $credentials)->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_signup_cannot_create_an_account_or_reuse_a_handle(): void
    {
        $this->creator('piano');
        $this->postJson('/register', [
            'email' => 'piano@example.test', 'handle' => '@PIANO', 'password' => 'mismatch',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'password', 'handle', 'terms']);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('channels', 1);
        $this->assertGuest();
    }

    public function test_settings_persist_and_replacing_an_avatar_removes_only_the_old_image(): void
    {
        $disk = Storage::fake('local');
        $user = $this->creator('jules');
        $fields = ['channel_name' => 'Night Music', 'handle' => '@NightMusic', 'bio' => 'Acoustic sets', 'tags' => 'live, live, folk'];
        $this->actingAs($user)->patch('/settings/channel', $fields + [
            'avatar' => $this->picture(), 'banner' => $this->picture(),
        ])->assertRedirect('/settings/channel');
        $channel = $user->fresh()->activeChannel;
        $this->assertSame(['live', 'folk'], $channel->tags);
        $this->assertSame($channel->image, $user->fresh()->avatar);
        $disk->assertExists([$channel->image, $channel->cover]);
        $this->get('/channel/@nightmusic?tab=about')->assertOk()->assertSee('Night Music')->assertSee('Acoustic sets');
        $this->get('/channel-image/nightmusic/avatar')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->patch('/settings/channel', $fields + ['avatar' => $this->picture()])->assertRedirect();
        $disk->assertMissing($channel->image);
        $disk->assertExists([$channel->cover, $channel->fresh()->image]);
        $this->get('/channel/jules')->assertNotFound();
    }

    public function test_channel_switch_and_customization_enforce_ownership(): void
    {
        $owner = $this->creator('owner');
        $other = $this->creator('other');
        $this->actingAs($owner)->put('/settings/channel/active', ['channel_id' => $other->channel_id])->assertNotFound();
        $this->patchJson('/settings/channel', [
            'channel_name' => 'Mine', 'handle' => '@other', 'channel_id' => $other->channel_id,
            'avatar' => UploadedFile::fake()->createWithContent('avatar.jpg', 'invalid'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['handle', 'channel_id', 'avatar']);
        $this->post('/channels', ['name' => 'Live events', 'handle' => 'events'])->assertRedirect('/channels');
        $this->assertSame('events', $owner->fresh()->activeChannel->handle);
        $this->assertSame('other', $other->fresh()->activeChannel->handle);
    }
}
