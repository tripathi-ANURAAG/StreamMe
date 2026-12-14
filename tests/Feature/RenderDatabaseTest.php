<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class RenderDatabaseTest extends TestCase
{
    public static function settings(): array
    {
        $fields = [
            'DB_HOST' => 'localhost', 'DB_DATABASE' => 'testing',
            'DB_USERNAME' => 'tester', 'DB_PASSWORD' => 'fake-password',
        ];
        $uri = 'postgresql://tester:fake-password%40test@localhost:5432/testing';

        return [
            'individual fields' => [$fields, true],
            'Neon URL' => [['DATABASE_URL' => $uri.'?sslmode=require&channel_binding=require'], true],
            'Laravel URL takes precedence' => [['DB_URL' => $uri, 'DATABASE_URL' => 'invalid'], true],
            'missing password' => [['DB_PASSWORD' => ''] + $fields, false],
            'invalid URL' => [['DB_URL' => 'invalid'], false],
            'unencrypted URL' => [['DB_URL' => $uri.'?sslmode=disable'], false],
            'unencrypted fields' => [['DB_SSLMODE' => 'prefer'] + $fields, false],
        ];
    }

    #[DataProvider('settings')]
    public function test_render_postgres_preflight(array $settings, bool $valid): void
    {
        $process = new Process([PHP_BINARY, 'deploy/check-postgres.php'], dirname(__DIR__, 2), $settings + [
            'DB_URL' => false, 'DATABASE_URL' => false, 'DB_SSLMODE' => 'require',
            'DB_HOST' => false, 'DB_DATABASE' => false, 'DB_USERNAME' => false, 'DB_PASSWORD' => false,
        ]);
        $process->run();
        $this->assertSame($valid, $process->isSuccessful());
        $this->assertStringNotContainsString('fake-password', $process->getErrorOutput().$process->getOutput());
    }
}
