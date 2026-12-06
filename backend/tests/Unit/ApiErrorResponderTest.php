<?php

namespace Tests\Unit;

use App\Support\ApiErrorResponder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Tests\TestCase;

class ApiErrorResponderTest extends TestCase
{
    private function apiRequest(): Request
    {
        return Request::create('/api/anything', 'GET');
    }

    public function test_it_ignores_requests_that_are_neither_api_nor_json(): void
    {
        $request = Request::create('/some-page', 'GET');

        $this->assertNull((new ApiErrorResponder)(new NotFoundHttpException, $request));
    }

    public function test_it_maps_http_exceptions_to_their_status_and_message(): void
    {
        $response = (new ApiErrorResponder)(new NotFoundHttpException, $this->apiRequest());

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(['message' => __('errors.not_found')], $response->getData(true));
    }

    public function test_it_keeps_the_headers_of_the_exception(): void
    {
        $exception = new TooManyRequestsHttpException(30);

        $response = (new ApiErrorResponder)($exception, $this->apiRequest());

        $this->assertSame(429, $response->getStatusCode());
        $this->assertSame('30', $response->headers->get('Retry-After'));
    }

    public function test_it_leaves_validation_errors_to_laravel(): void
    {
        $exception = ValidationException::withMessages(['name' => 'Required']);

        $this->assertNull((new ApiErrorResponder)($exception, $this->apiRequest()));
    }

    public function test_it_hides_unexpected_errors_unless_debugging(): void
    {
        config(['app.debug' => false]);
        $response = (new ApiErrorResponder)(new RuntimeException('secret'), $this->apiRequest());
        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringNotContainsString('secret', (string) $response->getContent());

        config(['app.debug' => true]);
        $this->assertNull((new ApiErrorResponder)(new RuntimeException('secret'), $this->apiRequest()));
    }
}
