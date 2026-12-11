<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\VerifyEmailFrontend;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetAndVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config()->set('links.frontend_url', 'https://loan-track-it.netlify.app');
    }

    public function test_forgot_password_sends_a_reset_link(): void
    {
        $user = User::factory()->create(['email' => 'alice@mail.com']);

        $this->postJson('/api/forgot-password', ['email' => 'alice@mail.com'])
            ->assertOk()
            ->assertJson(['success' => true]);

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_unknown_email_does_not_reveal_account_existence(): void
    {
        $this->postJson('/api/forgot-password', ['email' => 'nobody@mail.com'])
            ->assertOk()
            ->assertJson(['success' => true]);

        Notification::assertNothingSent();
    }

    public function test_reset_password_works_and_token_is_single_use(): void
    {
        $user = User::factory()->create(['email' => 'bob@mail.com']);

        $this->postJson('/api/forgot-password', ['email' => 'bob@mail.com'])->assertOk();

        $token = null;
        Notification::assertSentTo(
            $user,
            ResetPasswordNotification::class,
            function (ResetPasswordNotification $notification) use (&$token) {
                $token = $notification->token;
                return true;
            }
        );
        $this->assertNotNull($token);

        $payload = [
            'token'                 => $token,
            'email'                 => 'bob@mail.com',
            'password'              => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ];

        $this->postJson('/api/reset-password', $payload)
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertTrue(Hash::check('brand-new-password', $user->fresh()->password));

        $this->postJson('/api/reset-password', $payload)
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_verification_link_marks_email_as_verified(): void
    {
        $user    = User::factory()->create(['email' => 'carol@mail.com']);
        $hash    = sha1($user->email);
        $expires = now()->addHour()->getTimestamp();

        $query = http_build_query([
            'id'      => $user->id,
            'hash'    => $hash,
            'expires' => $expires,
        ]);
        $signature = hash_hmac(
            'sha256',
            config('links.frontend_url').'/verify-email?'.$query,
            app('encrypter')->getKey()
        );

        $this->getJson("/api/email/verify/{$user->id}/{$hash}?{$query}&signature={$signature}")
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_tampered_verification_link_is_rejected(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'dave@mail.com']);
        $hash = sha1($user->email);
        $query = http_build_query([
            'id'      => $user->id,
            'hash'    => $hash,
            'expires' => now()->addHour()->getTimestamp(),
        ]);

        $this->getJson("/api/email/verify/{$user->id}/{$hash}?{$query}&signature=bad-signature")
            ->assertStatus(403);

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_resend_verification_requires_a_session(): void
    
    {
        $user = User::factory()->unverified()->create(['email' => 'erin@mail.com']);

        $this->getJson('/api/email/verification-notification')->assertStatus(401);

        $this->actingAs($user)->getJson('/api/email/verification-notification')
            ->assertOk()
            ->assertJson(['success' => true]);

        Notification::assertSentTo($user, VerifyEmailFrontend::class);
    }
}