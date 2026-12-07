<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

class PasswordTest extends TestCase
{
    use RefreshesDatabase;

    private const OLD = 'old-password-1';

    private const NEW = 'new-password-2';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Referer' => 'http://localhost', 'Origin' => 'http://localhost']);
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'current_password' => self::OLD,
            'password' => self::NEW,
            'password_confirmation' => self::NEW,
        ], $overrides);
    }

    public function test_a_user_changes_their_password_with_the_current_one(): void
    {
        $user = User::factory()->create(['password' => self::OLD]);

        $this->actingAs($user, 'web')->putJson('/api/profile/password', $this->payload())->assertNoContent();

        $this->assertTrue(Hash::check(self::NEW, $user->fresh()->password));
    }

    public function test_the_current_password_must_be_right(): void
    {
        $user = User::factory()->create(['password' => self::OLD]);

        $this->actingAs($user, 'web')
            ->putJson('/api/profile/password', $this->payload(['current_password' => 'not-it']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->assertTrue(Hash::check(self::OLD, $user->fresh()->password));
    }

    public function test_the_new_password_needs_eight_characters_a_matching_confirmation_and_to_be_new(): void
    {
        $user = User::factory()->create(['password' => self::OLD]);
        $this->actingAs($user, 'web');

        $this->putJson('/api/profile/password', $this->payload(['password' => 'short', 'password_confirmation' => 'short']))
            ->assertJsonValidationErrors('password');
        $this->putJson('/api/profile/password', $this->payload(['password_confirmation' => 'something-else-3']))
            ->assertJsonValidationErrors('password');
        $this->putJson('/api/profile/password', $this->payload(['password' => self::OLD, 'password_confirmation' => self::OLD]))
            ->assertJsonValidationErrors('password');

        $this->assertTrue(Hash::check(self::OLD, $user->fresh()->password));
    }

    public function test_it_explains_itself_in_spanish(): void
    {
        $user = User::factory()->create(['password' => self::OLD]);

        $this->actingAs($user, 'web')
            ->withHeader('Accept-Language', 'es')
            ->putJson('/api/profile/password', $this->payload(['current_password' => 'not-it']))
            ->assertJsonPath('errors.current_password.0', 'La contraseña es incorrecta.');
    }

    public function test_it_needs_a_session(): void
    {
        $this->putJson('/api/profile/password', $this->payload())->assertUnauthorized();
    }

    public function test_this_session_stays_signed_in_and_other_sessions_end(): void
    {
        $user = User::factory()->create(['password' => self::OLD]);
        $oldHash = $user->password;

        // Another device signed in earlier: its session carries the hash of the old password.
        $this->actingAs($user, 'web')->withSession(['password_hash_web' => $oldHash])
            ->putJson('/api/profile/password', $this->payload())->assertNoContent();
        $this->assertNotNull(session('password_hash_web'));
        $this->assertNotSame($oldHash, session('password_hash_web'));

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->actingAs($user->fresh(), 'web')->withSession(['password_hash_web' => $oldHash])
            ->getJson('/api/user')->assertUnauthorized();
    }
}
