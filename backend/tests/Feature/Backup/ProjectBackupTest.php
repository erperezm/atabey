<?php

namespace Tests\Feature\Backup;

use App\Backup\ProjectDump;
use App\Models\Project;
use App\Models\User;
use App\Projects\CurrentProject;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AssertsProjectIsolation;
use Tests\Concerns\RefreshesDatabase;
use Tests\Support\Widget;
use Tests\TestCase;

class ProjectBackupTest extends TestCase
{
    use AssertsProjectIsolation;
    use RefreshesDatabase;

    public function test_a_project_admin_downloads_a_sql_script(): void
    {
        [$project, $admin] = $this->projectWithMember('admin');

        $response = $this->actingAs($admin)->get("/api/projects/{$project->id}/backup");

        $response->assertOk();
        $this->assertStringContainsString('attachment; filename=atabey-demo-project-', (string) $response->headers->get('content-disposition'));
        $this->assertStringContainsString('INSERT INTO `projects`', $response->streamedContent());
    }

    public function test_only_project_admins_may_download_it(): void
    {
        foreach (['viewer', 'operator'] as $role) {
            [$project, $user] = $this->projectWithMember($role);

            $this->actingAs($user)->get("/api/projects/{$project->id}/backup")->assertForbidden();
        }
    }

    public function test_it_is_isolated_like_every_project_endpoint(): void
    {
        $this->assertProjectIsolated('GET', '/api/projects/{project}/backup');
    }

    public function test_the_script_holds_only_this_projects_data(): void
    {
        [$a] = $this->projectWithMember('admin');
        [$b] = $this->projectWithMember('admin');
        $this->widget($a, 'A-1', 'Alpha');
        $this->widget($b, 'B-1', 'Bravo secret');

        $sql = $this->dump($a);

        $this->assertStringContainsString('Alpha', $sql);
        $this->assertStringNotContainsString('Bravo secret', $sql);
    }

    public function test_the_script_restores_the_data_exactly(): void
    {
        [$project, $admin] = $this->projectWithMember('admin');
        $this->widget($project, 'W-1', "O'Brien \\ \"quoted\" ñandú 日本");
        $this->widget($project, 'W-2', 'Plain', parentId: 7);
        $sql = $this->dump($project);
        $before = DB::table('isolation_widgets')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        // Deleting the project removes its widgets and memberships (cascade); the script brings them back.
        DB::table('projects')->where('id', $project->id)->delete();
        $this->assertSame(0, DB::table('isolation_widgets')->count());

        DB::unprepared($sql);

        $this->assertSame($before, DB::table('isolation_widgets')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all());
        $this->assertSame('admin', DB::table('project_user')->where('project_id', $project->id)->where('user_id', $admin->id)->value('role'));
        $this->assertSame('Demo project', DB::table('projects')->where('id', $project->id)->value('name'));
    }

    public function test_large_tables_are_written_in_several_inserts(): void
    {
        [$project] = $this->projectWithMember('admin');
        foreach (range(1, 1100) as $i) {
            DB::table('isolation_widgets')->insert(['project_id' => $project->id, 'code' => "C-$i", 'name' => "Widget $i", 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->assertSame(3, substr_count($this->dump($project), 'INSERT INTO `isolation_widgets`'));
    }

    /** @return array{0: Project, 1: User} */
    private function projectWithMember(string $role): array
    {
        $project = Project::factory()->create(['name' => 'Demo project']);
        $user = User::factory()->create();
        $project->members()->attach($user, ['role' => $role]);

        return [$project, $user];
    }

    private function widget(Project $project, string $code, string $name, ?int $parentId = null): void
    {
        app(CurrentProject::class)->runAs($project, fn () => Widget::query()->create(['code' => $code, 'name' => $name, 'parent_id' => $parentId]));
    }

    private function dump(Project $project): string
    {
        $sql = '';
        (new ProjectDump)->write($project, function (string $chunk) use (&$sql): void {
            $sql .= $chunk;
        });

        return $sql;
    }
}
