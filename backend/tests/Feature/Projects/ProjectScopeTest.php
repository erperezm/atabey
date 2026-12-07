<?php

namespace Tests\Feature\Projects;

use App\Models\Project;
use App\Projects\CurrentProject;
use App\Projects\MissingProjectException;
use App\Projects\ProjectScope;
use App\Rules\ExistsInProject;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Tests\Concerns\BuildsProjects;
use Tests\Concerns\RefreshesDatabase;
use Tests\Support\Widget;
use Tests\TestCase;

class ProjectScopeTest extends TestCase
{
    use BuildsProjects;
    use RefreshesDatabase;

    private CurrentProject $current;

    protected function setUp(): void
    {
        parent::setUp();
        $this->current = app(CurrentProject::class);
    }

    private function widget(Project $project, string $code): Widget
    {
        return $this->current->runAs($project, fn () => Widget::query()->create(['code' => $code, 'name' => $code]));
    }

    public function test_reads_only_return_rows_of_the_current_project(): void
    {
        $a = $this->makeProject('A');
        $b = $this->makeProject('B');
        $this->widget($a, 'W1');
        $this->widget($b, 'W2');

        $this->current->set($a);

        $this->assertSame(['W1'], Widget::query()->pluck('code')->all());
        $this->assertNull(Widget::query()->where('code', 'W2')->first());
        $this->assertSame(1, Widget::query()->count());
    }

    public function test_without_a_current_project_nothing_is_visible(): void
    {
        $this->widget($this->makeProject(), 'W1');

        $this->assertFalse($this->current->has());
        $this->assertSame(0, Widget::query()->count());
    }

    public function test_create_stamps_the_current_project(): void
    {
        $project = $this->makeProject();
        $this->current->set($project);

        $widget = Widget::query()->create(['code' => 'W1', 'name' => 'One']);

        $this->assertSame($project->id, $widget->project_id);
    }

    public function test_create_without_a_current_project_fails(): void
    {
        $this->expectException(MissingProjectException::class);

        Widget::query()->create(['code' => 'W1', 'name' => 'One']);
    }

    public function test_create_cannot_target_another_project(): void
    {
        $a = $this->makeProject('A');
        $b = $this->makeProject('B');
        $this->current->set($a);

        $widget = new Widget(['code' => 'W1', 'name' => 'One']);
        $widget->project_id = $b->id;

        $this->expectException(MissingProjectException::class);
        $widget->save();
    }

    public function test_a_row_cannot_be_moved_to_another_project(): void
    {
        $a = $this->makeProject('A');
        $b = $this->makeProject('B');
        $widget = $this->widget($a, 'W1');

        $widget->project_id = $b->id;

        $this->expectException(MissingProjectException::class);
        $widget->save();
    }

    public function test_run_as_restores_the_previous_project(): void
    {
        $a = $this->makeProject('A');
        $b = $this->makeProject('B');
        $this->current->set($a);

        $inside = $this->current->runAs($b, fn () => $this->current->id());

        $this->assertSame($b->id, $inside);
        $this->assertSame($a->id, $this->current->id());
    }

    public function test_run_as_restores_the_project_when_the_callback_fails(): void
    {
        $a = $this->makeProject('A');
        $b = $this->makeProject('B');
        $this->current->set($a);

        try {
            $this->current->runAs($b, fn () => throw new \RuntimeException('boom'));
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertSame($a->id, $this->current->id());
    }

    public function test_the_scope_can_be_lifted_on_purpose(): void
    {
        $this->widget($this->makeProject('A'), 'W1');
        $this->widget($this->makeProject('B'), 'W2');

        $this->assertSame(2, Widget::query()->withoutGlobalScope(ProjectScope::class)->count());
    }

    public function test_the_same_code_can_repeat_across_projects_but_not_inside_one(): void
    {
        $a = $this->makeProject('A');
        $b = $this->makeProject('B');
        $this->widget($a, 'W1');
        $this->widget($b, 'W1');

        $this->expectException(QueryException::class);
        $this->widget($a, 'W1');
    }

    public function test_exists_in_project_accepts_only_rows_of_the_current_project(): void
    {
        $a = $this->makeProject('A');
        $b = $this->makeProject('B');
        $mine = $this->widget($a, 'W1');
        $theirs = $this->widget($b, 'W2');
        $this->current->set($a);

        $check = fn (mixed $id): bool => Validator::make(
            ['widget_id' => $id],
            ['widget_id' => [new ExistsInProject('isolation_widgets')]],
        )->passes();

        $this->assertTrue($check($mine->id));
        $this->assertFalse($check($theirs->id));
        $this->assertFalse($check(999999));
        $this->assertFalse($check(['x']));
    }

    public function test_exists_in_project_fails_without_a_current_project(): void
    {
        $widget = $this->widget($this->makeProject(), 'W1');

        $passes = Validator::make(
            ['widget_id' => $widget->id],
            ['widget_id' => [new ExistsInProject('isolation_widgets')]],
        )->passes();

        $this->assertFalse($passes);
    }
}
