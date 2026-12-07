<?php

namespace Tests\Concerns;

use App\Models\Project;
use App\Models\User;

/**
 * Reusable isolation check for every endpoint under /api/projects/{project}/... (ADR 0007).
 *
 * Each new endpoint adds one line to its test:
 *
 *     $this->assertProjectIsolated('GET', '/api/projects/{project}/products');
 *
 * The URI keeps the `{project}` placeholder. The assertion proves that someone who belongs to
 * another project, and an anonymous caller, cannot reach the endpoint of this project.
 */
trait AssertsProjectIsolation
{
    use BuildsProjects;

    /**
     * @param  array<string, mixed>  $data  Request body, when the verb needs one
     */
    protected function assertProjectIsolated(string $method, string $uri, array $data = []): void
    {
        $project = $this->makeProject('Target');
        $other = $this->makeProject('Other');
        $outsider = $this->makeMember($other);
        $url = str_replace('{project}', (string) $project->getKey(), $uri);

        $this->assertForbiddenFor($outsider, $method, $url, $data);

        $this->app['auth']->forgetGuards();
        $this->json($method, $url, $data)->assertUnauthorized();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertForbiddenFor(User $user, string $method, string $url, array $data): void
    {
        $this->actingAs($user);

        $this->json($method, $url, $data)->assertForbidden();
    }

    /** Project the given user is not a member of, for tests that need a foreign id. */
    protected function foreignProjectFor(User $user): Project
    {
        $foreign = $this->makeProject('Foreign');
        $this->assertFalse($foreign->members()->whereKey($user->getKey())->exists());

        return $foreign;
    }
}
