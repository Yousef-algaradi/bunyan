<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_SERVER['SCRIPT_NAME'], $_SERVER['REQUEST_URI']);
    }

    public function testXamppSubdirectoryBasePathAndPath(): void
    {
        $_SERVER['SCRIPT_NAME'] = '/bunyan-v2/public/index.php';
        $_SERVER['REQUEST_URI'] = '/bunyan-v2/public/dashboard?tab=overview';

        $basePath = Router::basePath();
        self::assertSame('/bunyan-v2/public', $basePath);
        self::assertSame('/dashboard', Router::path($basePath));
    }

    public function testRootPath(): void
    {
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_URI'] = '/';

        self::assertSame('', Router::basePath());
        self::assertSame('/', Router::path(''));
    }
}
