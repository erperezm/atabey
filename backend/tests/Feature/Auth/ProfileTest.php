<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshesDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Referer' => 'http://localhost', 'Origin' => 'http://localhost']);
    }

    public function test_a_user_changes_their_name_and_language(): void
    {
        $user = User::factory()->create(['name' => 'Ana', 'language' => null]);

        $this->actingAs($user, 'web')
            ->patchJson('/api/profile', ['name' => 'Ana María', 'language' => 'es'])
            ->assertOk()
            ->assertJsonPath('name', 'Ana María')
            ->assertJsonPath('language', 'es');

        $this->assertSame('es', $user->fresh()->language);
    }

    public function test_the_language_is_part_of_the_signed_in_user(): void
    {
        $user = User::factory()->create(['language' => 'es']);

        $this->actingAs($user, 'web')->getJson('/api/user')->assertJsonPath('language', 'es');
    }

    public function test_a_field_that_is_not_sent_stays_as_it_was(): void
    {
        $user = User::factory()->create(['name' => 'Ana', 'language' => 'es']);

        $this->actingAs($user, 'web')->patchJson('/api/profile', ['name' => 'Bea'])->assertOk();

        $this->assertSame('es', $user->fresh()->language);
    }

    public function test_it_refuses_an_unsupported_language_and_an_empty_name(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')
            ->patchJson('/api/profile', ['name' => '', 'language' => 'fr'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'language']);
    }

    public function test_email_and_platform_admin_flag_cannot_be_changed_here(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com', 'is_platform_admin' => false]);

        $this->actingAs($user, 'web')
            ->patchJson('/api/profile', ['email' => 'x@example.com', 'is_platform_admin' => true])
            ->assertOk();

        $fresh = $user->fresh();
        $this->assertSame('ana@example.com', $fresh->email);
        $this->assertFalse($fresh->is_platform_admin);
    }

    public function test_it_needs_a_session(): void
    {
        $this->patchJson('/api/profile', ['name' => 'Ana'])->assertUnauthorized();
    }
}
