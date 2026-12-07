<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshesDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Referer' => 'http://localhost', 'Origin' => 'http://localhost']);
    }

    /** Asks for a link and returns the token that went into the email. */
    private function requestToken(User $user): string
    {
        Notification::fake();
        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertNoContent();

        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        return (string) $token;
    }

    public function test_a_link_is_emailed_to_a_user_who_asks_for_one(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->postJson('/api/forgot-password', ['email' => 'ana@example.com'])->assertNoContent();

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_the_email_links_to_the_app_and_is_in_the_users_language(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $notification = new ResetPasswordNotification('abc123');

        $mail = $notification->toMail($user);

        $this->assertStringContainsString('/reset-password?token=abc123&email=ana%40example.com', $mail->actionUrl);
        $this->assertSame('Reset your password', $mail->subject);
        $this->assertStringContainsString('60 minutes', implode(' ', $mail->outroLines));

        app()->setLocale('es');
        $this->assertSame('Restablece tu contraseña', $notification->toMail($user)->subject);
    }

    public function test_an_unknown_email_gets_the_same_answer_and_no_email(): void
    {
        Notification::fake();

        $this->postJson('/api/forgot-password', ['email' => 'nobody@example.com'])->assertNoContent();

        Notification::assertNothingSent();
    }

    public function test_a_deactivated_user_gets_no_link(): void
    {
        Notification::fake();
        $user = User::factory()->create(['is_active' => false]);

        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertNoContent();

        Notification::assertNothingSent();
    }

    public function test_the_email_must_look_like_one(): void
    {
        $this->postJson('/api/forgot-password', ['email' => 'nope'])->assertJsonValidationErrors('email');
    }

    public function test_asking_too_often_is_limited(): void
    {
        Notification::fake();

        foreach (range(1, 5) as $_) {
            $this->postJson('/api/forgot-password', ['email' => 'a@example.com'])->assertNoContent();
        }

        $this->postJson('/api/forgot-password', ['email' => 'a@example.com'])->assertStatus(429);
    }

    public function test_the_link_sets_a_new_password_and_works_only_once(): void
    {
        $user = User::factory()->create(['password' => 'old-password-1']);
        $token = $this->requestToken($user);
        $body = ['token' => $token, 'email' => $user->email, 'password' => 'brand-new-pass-2', 'password_confirmation' => 'brand-new-pass-2'];

        $this->postJson('/api/reset-password', $body)->assertNoContent();

        $this->assertTrue(Hash::check('brand-new-pass-2', $user->fresh()->password));

        $this->postJson('/api/reset-password', [...$body, 'password' => 'another-pass-3', 'password_confirmation' => 'another-pass-3'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
        $this->assertTrue(Hash::check('brand-new-pass-2', $user->fresh()->password));
    }

    public function test_a_link_expires_after_sixty_minutes(): void
    {
        $user = User::factory()->create(['password' => 'old-password-1']);
        $token = $this->requestToken($user);

        $this->travel(61)->minutes();

        $this->postJson('/api/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'brand-new-pass-2', 'password_confirmation' => 'brand-new-pass-2'])
            ->assertUnprocessable();
        $this->assertTrue(Hash::check('old-password-1', $user->fresh()->password));
    }

    public function test_a_wrong_token_changes_nothing_and_is_explained_in_spanish(): void
    {
        $user = User::factory()->create(['password' => 'old-password-1']);

        $this->withHeader('Accept-Language', 'es')
            ->postJson('/api/reset-password', ['token' => 'wrong', 'email' => $user->email, 'password' => 'brand-new-pass-2', 'password_confirmation' => 'brand-new-pass-2'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'El enlace para restablecer la contraseña no es válido o ya venció.');
        $this->assertTrue(Hash::check('old-password-1', $user->fresh()->password));
    }

    public function test_the_new_password_needs_eight_characters_and_a_matching_confirmation(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->postJson('/api/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertJsonValidationErrors('password');
        $this->postJson('/api/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'long-enough-1', 'password_confirmation' => 'different-1'])
            ->assertJsonValidationErrors('password');
    }

    public function test_resetting_ends_the_sessions_that_were_open(): void
    {
        $user = User::factory()->create(['password' => 'old-password-1']);
        $oldHash = $user->password;
        $token = Password::createToken($user);

        $this->postJson('/api/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'brand-new-pass-2', 'password_confirmation' => 'brand-new-pass-2'])
            ->assertNoContent();

        $this->app['auth']->forgetGuards();
        $this->actingAs($user->fresh(), 'web')->withSession(['password_hash_web' => $oldHash])
            ->getJson('/api/user')->assertUnauthorized();
    }
}
