<?php
declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

final class PackageEnvironmentTest extends TestCase
{
    public function testExampleEnvironmentTargetsXamppMysql(): void
    {
        $root = dirname(__DIR__);
        $env = (string) file_get_contents($root . '/.env.example');

        self::assertStringContainsString("APP_URL=http://localhost:8000/bunyan/public\n", $env);
        self::assertStringContainsString("DB_CONNECTION=mysql\n", $env);
        self::assertStringContainsString("DB_DATABASE=bunyan_v2\n", $env);
        self::assertStringNotContainsString('DB_CONNECTION=sqlite', $env);
        self::assertStringNotContainsString('bunyan-preview.sqlite', $env);
        self::assertStringNotContainsString('127.0.0.1:8092', $env);
    }

    public function testPackageBuilderCannotCopyDeveloperEnvironment(): void
    {
        $root = dirname(__DIR__);
        $scriptPath = $root . '/scripts/build-packages.sh';
        self::assertFileExists($scriptPath);

        $script = (string) file_get_contents($scriptPath);

        // The local preview .env is excluded from staging, and the ready
        // package receives a fresh copy of .env.example only.
        self::assertStringContainsString("--exclude='/.env'", $script);
        self::assertStringContainsString('cp "$ROOT/.env.example" "$READY_STAGE/.env"', $script);

        // The finished ZIP itself is inspected before delivery.
        self::assertStringContainsString('unzip -p "$READY_TMP" .env', $script);
        self::assertStringContainsString("grep -Fxq 'DB_CONNECTION=mysql'", $script);
        self::assertStringContainsString("grep -Fxq 'DB_DATABASE=bunyan_v2'", $script);
        self::assertStringContainsString('bunyan-preview\\.sqlite', $script);
    }
}
