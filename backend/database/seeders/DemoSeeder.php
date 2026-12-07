<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\User;
use App\Projects\ProjectRole;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Sample data for two independent projects, to test by hand and in end-to-end tests (ATB-0.11).
 *
 * - One platform administrator (creates projects and users, belongs to no project).
 * - Each project has an administrator, an operator and a viewer.
 * - `multi@atabey.test` has a different role in each project: admin in the first, viewer in the second.
 *
 * Every demo user signs in with the password `password`, so it must never reach a real server:
 * the seeder refuses to run in production. It can run again at any time and does not duplicate
 * anything. Stories that add products, batches and expiry dates extend it with their own data.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'password';

    public const PROJECTS = ['Agroquímicos del Cibao', 'Abonos Orgánicos Taína'];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo data must never be seeded in production.');
        }

        $this->user('Platform Admin', 'platform@atabey.test', platformAdmin: true);

        $cibao = $this->project(self::PROJECTS[0]);
        $taina = $this->project(self::PROJECTS[1]);

        $this->member($cibao, 'Cibao Admin', 'admin.cibao@atabey.test', ProjectRole::Admin);
        $this->member($cibao, 'Cibao Operator', 'operator.cibao@atabey.test', ProjectRole::Operator);
        $this->member($cibao, 'Cibao Viewer', 'viewer.cibao@atabey.test', ProjectRole::Viewer);

        $this->member($taina, 'Taína Admin', 'admin.taina@atabey.test', ProjectRole::Admin);
        $this->member($taina, 'Taína Operator', 'operator.taina@atabey.test', ProjectRole::Operator);
        $this->member($taina, 'Taína Viewer', 'viewer.taina@atabey.test', ProjectRole::Viewer);

        // One person, a different role in each project.
        $multi = $this->member($cibao, 'Multi Project', 'multi@atabey.test', ProjectRole::Admin);
        $taina->members()->syncWithoutDetaching([$multi->id => ['role' => ProjectRole::Viewer->value]]);
    }

    private function project(string $name): Project
    {
        return Project::query()->firstOrCreate(['name' => $name]);
    }

    private function user(string $name, string $email, bool $platformAdmin = false): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => $name,
            'password' => self::PASSWORD,
            'email_verified_at' => now(),
            'is_platform_admin' => $platformAdmin,
        ])->save();

        return $user;
    }

    private function member(Project $project, string $name, string $email, ProjectRole $role): User
    {
        $user = $this->user($name, $email);
        $project->members()->syncWithoutDetaching([$user->id => ['role' => $role->value]]);

        return $user;
    }
}
