<?php
declare(strict_types=1);

use App\Controllers\SetupController;
use PHPUnit\Framework\TestCase;

final class SetupStateTest extends TestCase
{
    public function testMissingMysqlDatabaseNeedsMigrationNotUnavailable(): void
    {
        $e = new PDOException("SQLSTATE[HY000] [1049] Unknown database 'bunyan_v2'");
        $e->errorInfo = ['HY000', 1049, "Unknown database 'bunyan_v2'"];

        self::assertSame('needs_migration', SetupController::classifyDatabaseError($e, 'mysql'));
    }

    public function testMissingMysqlDatabaseDetectedFromMessageAlone(): void
    {
        $e = new PDOException("SQLSTATE[HY000] [1049] Unknown database 'bunyan_v2'");

        self::assertSame('needs_migration', SetupController::classifyDatabaseError($e, 'mysql'));
    }

    public function testUnreachableMysqlServerIsUnavailable(): void
    {
        $e = new PDOException('SQLSTATE[HY000] [2002] Connection refused');
        $e->errorInfo = ['HY000', 2002, 'Connection refused'];

        self::assertSame('database_unavailable', SetupController::classifyDatabaseError($e, 'mysql'));
    }

    public function testAccessDeniedIsUnavailable(): void
    {
        $e = new PDOException("SQLSTATE[HY000] [1045] Access denied for user 'root'@'localhost'");
        $e->errorInfo = ['HY000', 1045, 'Access denied'];

        self::assertSame('database_unavailable', SetupController::classifyDatabaseError($e, 'mysql'));
    }

    public function testFrontControllerDoesNotInstantiateDatabaseControllersBeforeRouting(): void
    {
        $index = (string) file_get_contents(dirname(__DIR__) . '/public/index.php');

        // Controllers that connect in their constructor must only be created
        // inside route closures, otherwise /setup dies with 1049 on a fresh
        // install before the setup page can offer to create the database.
        self::assertDoesNotMatchRegularExpression(
            '/^\s*\$\w+\s*=\s*new\s+\w+Controller\s*\(/m',
            $index
        );
        self::assertStringContainsString("'/setup', fn () => (new SetupController", $index);
    }
}
