<?php

namespace Tests\Feature\Auth;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshesDatabase;

    /** Sanctum treats a request as the SPA's (session + CSRF) when it comes from a stateful domain. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Referer' => 'http://localhost', 'Origin' => 'http://localhost']);
        RateLimiter::clear('x');
    }

    public function test_a_user_signs_in_with_email_and_password(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com', 'password' => 'a-good-password']);
        $project = Project::factory()->create(['name' => 'Cibao']);
        $project->members()->attach($user, ['role' => 'operator']);

        $this->postJson('/api/login', ['email' => 'ana@example.com', 'password' => 'a-good-password'])
            ->assertOk()
            ->assertJsonPath('email', 'ana@example.com')
            ->assertJsonPath('projects.0.name', 'Cibao')
            ->assertJsonPath('projects.0.role', 'operator')
            ->assertJsonMissingPath('password');

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_a_wrong_password_and_an_unknown_email_get_the_same_answer(): void
    {
        User::factory()->create(['email' => 'ana@example.com', 'password' => 'a-good-password']);

        $wrong = $this->postJson('/api/login', ['email' => 'ana@example.com', 'password' => 'nope-nope']);
        $unknown = $this->postJson('/api/login', ['email' => 'nobody@example.com', 'password' => 'nope-nope']);

        $wrong->assertUnprocessable()->assertJsonPath('errors.email.0', __('auth.failed'));
        $unknown->assertUnprocessable()->assertJsonPath('errors.email.0', __('auth.failed'));
        $this->assertGuest('web');
    }

    public function test_a_deactivated_user_cannot_sign_in(): void
    {
        User::factory()->create(['email' => 'ana@example.com', 'password' => 'a-good-password', 'is_active' => false]);

        $this->postJson('/api/login', ['email' => 'ana@example.com', 'password' => 'a-good-password'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', __('auth.failed'));
        $this->assertGuest('web');
    }

    public function test_five_failed_attempts_lock_the_account_for_a_minute(): void
    {
        User::factory()->create(['email' => 'ana@example.com', 'password' => 'a-good-password']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['email' => 'ana@example.com', 'password' => 'wrong-wrong'])->assertUnprocessable();
        }

        // Even the right password is refused while locked.
        $this->postJson('/api/login', ['email' => 'ana@example.com', 'password' => 'a-good-password'])
            ->assertStatus(429);
        $this->assertGuest('web');

        $this->travel(61)->seconds();
        $this->postJson('/api/login', ['email' => 'ana@example.com', 'password' => 'a-good-password'])->assertOk();
    }

    public function test_the_lock_is_per_email_so_one_person_cannot_lock_everyone(): void
    {
        User::factory()->create(['email' => 'ana@example.com', 'password' => 'a-good-password']);
        User::factory()->create(['email' => 'luis@example.com', 'password' => 'another-password']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['email' => 'ana@example.com', 'password' => 'wrong-wrong']);
        }

        $this->postJson('/api/login', ['email' => 'luis@example.com', 'password' => 'another-password'])->assertOk();
    }

    public function test_a_success_clears_the_failed_attempts(): void
    {
        User::factory()->create(['email' => 'ana@example.com', 'password' => 'a-good-password']);

        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/login', ['email' => 'ana@example.com', 'password' => 'wrong-wrong']);
        }
        $this->postJson('/api/login', ['email' => 'ana@example.com', 'password' => 'a-good-password'])->assertOk();
        $this->app['auth']->forgetGuards(); // a new request starts without the earlier one's user

        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/login', ['email' => 'ana@example.com', 'password' => 'wrong-wrong'])->assertUnprocessable();
        }
    }

    public function test_the_form_is_validated(): void
    {
        $this->postJson('/api/login', [])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
        $this->postJson('/api/login', ['email' => 'not-an-email', 'password' => 'x'])->assertJsonValidationErrors(['email']);
    }

    public function test_the_messages_follow_the_requested_language(): void
    {
        $this->postJson('/api/login', ['email' => 'nobody@example.com', 'password' => 'nope-nope'], ['Accept-Language' => 'es'])
            ->assertJsonPath('errors.email.0', __('auth.failed', [], 'es'));
    }

    public function test_signing_out_ends_the_session(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/logout')->assertNoContent();

        $this->assertGuest('web');
    }

    public function test_the_current_user_needs_a_session(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
        $this->postJson('/api/logout')->assertUnauthorized();

        $user = User::factory()->create();
        $this->actingAs($user)->getJson('/api/user')->assertOk()->assertJsonPath('id', $user->id);
    }

    public function test_the_last_project_is_remembered_and_returned_at_sign_in(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com', 'password' => 'a-good-password']);
        [$a, $b] = Project::factory()->count(2)->create();
        $a->members()->attach($user, ['role' => 'admin']);
        $b->members()->attach($user, ['role' => 'viewer']);

        $this->actingAs($user)->getJson("/api/projects/{$b->id}")->assertOk();
        $this->app['auth']->forgetGuards(); // a new request starts without the earlier one's user

        $this->postJson('/api/login', ['email' => 'ana@example.com', 'password' => 'a-good-password'])
            ->assertJsonPath('last_project_id', $b->id);
    }

    public function test_deleting_the_last_project_forgets_it(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create();
        $project->members()->attach($user, ['role' => 'admin']);
        $this->actingAs($user)->getJson("/api/projects/{$project->id}")->assertOk();

        $project->delete();

        $this->assertNull($user->fresh()->last_project_id);
    }
}
