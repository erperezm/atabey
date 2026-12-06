<?php

namespace Tests\Unit\Install;

use App\Install\EnvFile;
use PHPUnit\Framework\TestCase;

class EnvFileTest extends TestCase
{
    public function test_it_replaces_known_keys_and_keeps_the_rest(): void
    {
        $result = EnvFile::render("APP_NAME=Atabey\nDB_HOST=127.0.0.1\n# comment\n", ['DB_HOST' => 'db.local']);

        $this->assertSame("APP_NAME=Atabey\nDB_HOST=db.local\n# comment\n", $result);
    }

    public function test_it_activates_a_commented_key(): void
    {
        $this->assertSame("CACHE_PREFIX=atabey\n", EnvFile::render("# CACHE_PREFIX=\n", ['CACHE_PREFIX' => 'atabey']));
    }

    public function test_it_appends_keys_missing_from_the_template(): void
    {
        $this->assertSame("A=1\nSANCTUM_STATEFUL_DOMAINS=example.com\n", EnvFile::render("A=1\n", ['SANCTUM_STATEFUL_DOMAINS' => 'example.com']));
    }

    public function test_it_quotes_and_escapes_values_that_need_it(): void
    {
        $this->assertSame('"pa ss\\"w\\$rd#"', EnvFile::format('pa ss"w$rd#'));
        $this->assertSame('base64:abc+/=', EnvFile::format('base64:abc+/='));
        $this->assertSame('plain-value_1.2', EnvFile::format('plain-value_1.2'));
        $this->assertSame('', EnvFile::format(null));
        $this->assertSame('', EnvFile::format(''));
    }
}
