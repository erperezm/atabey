<?php

namespace Tests\Unit\Install;

use App\Install\InstallerToken;
use PHPUnit\Framework\TestCase;

class InstallerTokenTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'tok');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function test_it_is_not_configured_without_a_file_or_with_a_short_secret(): void
    {
        $this->assertFalse((new InstallerToken('/nonexistent/install.token', 20))->isConfigured());

        file_put_contents($this->file, 'short');
        $this->assertFalse((new InstallerToken($this->file, 20))->isConfigured());
    }

    public function test_it_matches_the_secret_ignoring_the_trailing_newline(): void
    {
        file_put_contents($this->file, "twenty-chars-secret-ok\n");
        $token = new InstallerToken($this->file, 20);

        $this->assertTrue($token->isConfigured());
        $this->assertTrue($token->matches('twenty-chars-secret-ok'));
        $this->assertFalse($token->matches('twenty-chars-secret-no'));
        $this->assertFalse($token->matches(''));
    }

    public function test_the_fingerprint_changes_with_the_secret(): void
    {
        file_put_contents($this->file, 'first-secret-first-secret');
        $first = (new InstallerToken($this->file, 20))->fingerprint();
        file_put_contents($this->file, 'other-secret-other-secret');

        $this->assertNotSame($first, (new InstallerToken($this->file, 20))->fingerprint());
    }
}
