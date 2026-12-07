<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Secure-by-default behaviour of an installed app (ATB-0.13). */
class ProductionSecurityTest extends TestCase
{
    public function test_plain_http_page_loads_are_redirected_to_https(): void
    {
        config(['atabey.security.force_https' => true]);

        $this->get('http://atabey.example.com/api/health?a=1')
            ->assertStatus(301)
            ->assertRedirect('https://atabey.example.com/api/health?a=1');
    }

    public function test_plain_http_writes_are_refused_not_redirected(): void
    {
        config(['atabey.security.force_https' => true]);

        $this->postJson('http://atabey.example.com/api/health')
            ->assertStatus(426)
            ->assertJsonPath('message', __('errors.https_required'));
    }

    public function test_secure_requests_pass_when_https_is_enforced(): void
    {
        config(['atabey.security.force_https' => true]);

        $this->getJson('https://atabey.example.com/api/health')->assertOk();
    }

    public function test_plain_http_is_allowed_when_https_is_not_enforced(): void
    {
        config(['atabey.security.force_https' => false]);

        $this->getJson('http://localhost/api/health')->assertOk();
    }

    public function test_responses_carry_the_security_headers(): void
    {
        $response = $this->getJson('http://localhost/api/health');

        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_is_sent_on_secure_responses_only(): void
    {
        $this->getJson('https://localhost/api/health')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_error_responses_carry_the_security_headers_too(): void
    {
        $this->getJson('/api/does-not-exist')
            ->assertNotFound()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_the_api_is_rate_limited(): void
    {
        config(['atabey.security.api_rate_limit' => 3]);

        for ($i = 0; $i < 3; $i++) {
            $this->getJson('/api/health')->assertOk();
        }

        $this->getJson('/api/health')
            ->assertStatus(429)
            ->assertJsonPath('message', __('errors.too_many_requests'));
    }

    public function test_the_default_time_zone_is_santo_domingo(): void
    {
        $this->assertSame('America/Santo_Domingo', config('app.timezone'));
    }
}
