<?php

namespace Tests\Feature\Docs;

use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\RefreshesDatabase;
use Tests\TestCase;

/** The OpenAPI document that frontend and backend share (ATB-0.15). */
class ApiDocumentationTest extends TestCase
{
    use RefreshesDatabase;

    private const COMMITTED = __DIR__.'/../../../../docs/api/openapi.json';

    public function test_the_document_describes_the_api_routes(): void
    {
        $document = $this->generate();

        $this->assertStringStartsWith('3.1', $document['openapi']);
        foreach (['/health', '/install/status', '/projects/{project}'] as $path) {
            $this->assertArrayHasKey($path, $document['paths']);
        }
    }

    public function test_the_committed_copy_is_up_to_date(): void
    {
        if (! is_file(self::COMMITTED)) {
            $this->markTestSkipped('The backend is running without the docs folder of the repository.');
        }

        $this->assertEquals(
            json_decode((string) file_get_contents(self::COMMITTED), true),
            $this->generate(),
            'The API changed. Run "composer docs:api" and commit docs/api/openapi.json.',
        );
    }

    public function test_the_pages_are_closed_outside_the_local_environment(): void
    {
        // The pages use the web middleware, which needs an application key (CI has no .env).
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

        $this->get('/api/docs')->assertForbidden();
        $this->get('/api/docs.json')->assertForbidden();
    }

    /** @return array<string, mixed> */
    private function generate(): array
    {
        $path = tempnam(sys_get_temp_dir(), 'openapi');
        Artisan::call('scramble:export', ['--path' => $path]);
        $document = json_decode((string) file_get_contents($path), true);
        unlink($path);

        return $document;
    }
}
