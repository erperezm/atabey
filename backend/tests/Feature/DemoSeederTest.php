<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshesDatabase;

    public function test_it_creates_two_projects_and_a_user_of_each_role(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(2, Project::query()->count());
        $this->assertSame(8, User::query()->count());

        foreach (Project::query()->get() as $project) {
            $roles = $project->members()->get()->pluck('pivot.role')->sort()->values()->all();
            $this->assertContains('admin', $roles);
            $this->assertContains('operator', $roles);
            $this->assertContains('viewer', $roles);
        }
    }

    public function test_the_platform_admin_belongs_to_no_project(): void
    {
        $this->seed(DemoSeeder::class);

        $admin = User::query()->where('email', 'platform@atabey.test')->firstOrFail();

        $this->assertTrue($admin->is_platform_admin);
        $this->assertSame(0, $admin->projects()->count());
    }

    public function test_one_user_has_a_different_role_in_each_project(): void
    {
        $this->seed(DemoSeeder::class);

        $roles = User::query()->where('email', 'multi@atabey.test')->firstOrFail()
            ->projects()->get()->mapWithKeys(fn (Project $p) => [$p->name => $p->pivot->role])->all();

        $this->assertSame([
            DemoSeeder::PROJECTS[0] => 'admin',
            DemoSeeder::PROJECTS[1] => 'viewer',
        ], $roles);
    }

    public function test_demo_users_sign_in_with_the_documented_password(): void
    {
        $this->seed(DemoSeeder::class);

        $user = User::query()->where('email', 'operator.cibao@atabey.test')->firstOrFail();

        $this->assertTrue(Hash::check(DemoSeeder::PASSWORD, $user->password));
    }

    public function test_running_it_again_duplicates_nothing_and_restores_the_roles(): void
    {
        $this->seed(DemoSeeder::class);
        $viewer = User::query()->where('email', 'viewer.cibao@atabey.test')->firstOrFail();
        $viewer->projects()->updateExistingPivot(Project::query()->where('name', DemoSeeder::PROJECTS[0])->value('id'), ['role' => 'admin']);

        $this->seed(DemoSeeder::class);

        $this->assertSame(2, Project::query()->count());
        $this->assertSame(8, User::query()->count());
        $this->assertSame('viewer', $viewer->projects()->first()->pivot->role);
    }

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        // Called directly: `db:seed` itself asks for confirmation in production and would never reach the seeder.
        $this->expectException(RuntimeException::class);
        (new DemoSeeder)->run();
    }
}
