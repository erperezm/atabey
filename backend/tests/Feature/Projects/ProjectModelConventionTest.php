<?php

namespace Tests\Feature\Projects;

use App\Projects\BelongsToProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/**
 * Guards the ADR 0007 convention: a model whose table has project_id must use BelongsToProject,
 * so nobody can add a business model that skips the global scope.
 */
class ProjectModelConventionTest extends TestCase
{
    use RefreshesDatabase;

    public function test_every_model_with_a_project_id_column_uses_the_project_trait(): void
    {
        $offenders = [];

        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            $reflection = new ReflectionClass($class);

            if (! $reflection->isSubclassOf(Model::class) || $reflection->isAbstract()) {
                continue;
            }

            /** @var Model $model */
            $model = $reflection->newInstance();

            if (Schema::hasColumn($model->getTable(), 'project_id') && ! in_array(BelongsToProject::class, class_uses_recursive($class), true)) {
                $offenders[] = $class;
            }
        }

        $this->assertSame([], $offenders, 'These models have project_id but do not use BelongsToProject.');
    }
}
