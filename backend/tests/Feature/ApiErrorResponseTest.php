<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * API failures come back as JSON with a message in the language the client asked for.
 */
class ApiErrorResponseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('api')->prefix('api/_test')->group(function (): void {
            Route::get('forbidden', fn () => abort(403));
            Route::get('csrf', fn () => throw new TokenMismatchException);
            Route::get('boom', fn () => throw new RuntimeException('secret internal detail'));
            Route::get('protected', fn () => 'ok')->middleware('auth:sanctum');
            Route::post('validated', fn (Request $request) => $request->validate(['name' => 'required']));
        });
    }

    public function test_unknown_route_returns_json_404_in_english_by_default(): void
    {
        $this->getJson('/api/does-not-exist')
            ->assertNotFound()
            ->assertExactJson(['message' => 'The requested resource was not found.']);
    }

    public function test_message_is_translated_with_accept_language(): void
    {
        $this->getJson('/api/does-not-exist', ['Accept-Language' => 'es'])
            ->assertNotFound()
            ->assertExactJson(['message' => 'No se encontró el recurso solicitado.']);
    }

    public function test_unsupported_language_falls_back_to_english(): void
    {
        $this->getJson('/api/does-not-exist', ['Accept-Language' => 'fr-FR,fr;q=0.9'])
            ->assertNotFound()
            ->assertJsonPath('message', 'The requested resource was not found.');
    }

    public function test_regional_spanish_is_served_in_spanish(): void
    {
        $this->getJson('/api/does-not-exist', ['Accept-Language' => 'es-DO,es;q=0.9,en;q=0.8'])
            ->assertJsonPath('message', 'No se encontró el recurso solicitado.');
    }

    public function test_unauthenticated_request_returns_401(): void
    {
        $this->getJson('/api/_test/protected')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'You must sign in to continue.']);

        $this->getJson('/api/_test/protected', ['Accept-Language' => 'es'])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Debes iniciar sesión para continuar.');
    }

    public function test_forbidden_request_returns_403(): void
    {
        $this->getJson('/api/_test/forbidden', ['Accept-Language' => 'es'])
            ->assertForbidden()
            ->assertExactJson(['message' => 'No tienes permiso para hacer eso.']);
    }

    public function test_wrong_http_method_returns_405_and_keeps_the_allow_header(): void
    {
        $this->postJson('/api/health')
            ->assertStatus(405)
            ->assertHeader('Allow')
            ->assertJsonPath('message', 'This method is not allowed for the requested resource.');
    }

    public function test_expired_csrf_token_returns_419(): void
    {
        $this->getJson('/api/_test/csrf')
            ->assertStatus(419)
            ->assertJsonPath('message', 'Your session security token expired. Please try again.');
    }

    public function test_unexpected_errors_return_500_without_leaking_internals(): void
    {
        $this->getJson('/api/_test/boom')
            ->assertStatus(500)
            ->assertExactJson(['message' => 'Something went wrong on our side. Please try again later.']);
    }

    public function test_validation_errors_keep_laravels_422_format(): void
    {
        $this->postJson('/api/_test/validated', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_every_error_message_exists_in_both_languages(): void
    {
        $english = require lang_path('en/errors.php');
        $spanish = require lang_path('es/errors.php');

        $this->assertSame(array_keys($english), array_keys($spanish));
    }
}
