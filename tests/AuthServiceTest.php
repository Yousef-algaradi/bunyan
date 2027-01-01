<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Core\Migrator;
use App\Models\Project;
use App\Models\User;
use App\Services\AuthService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AuthServiceTest extends TestCase
{
    private AuthService $auth;
    private User $users;

    protected function setUp(): void
    {
        Database::reset();
        $config = ['connection' => 'sqlite', 'database' => ':memory:'];
        (new Migrator($config))->migrate();
        $this->users = new User(Database::connection($config));
        $this->auth = new AuthService($this->users);
    }

    protected function tearDown(): void
    {
        Database::reset();
    }

    public function testFirstAdminCanBeCreatedAndCanLogin(): void
    {
        $admin = $this->auth->createFirstAdmin('Yousef', 'Yousef@Example.com', 'strong-password-123', 'strong-password-123');

        self::assertSame('admin', $admin['role']);
        self::assertSame('yousef@example.com', $admin['email']);
        self::assertArrayNotHasKey('password_hash', $admin);

        $login = $this->auth->attempt('yousef@example.com', 'strong-password-123');
        self::assertNotNull($login);
        self::assertSame((int) $admin['id'], (int) $login['id']);
        self::assertNotNull($login['last_login_at'] ?? $this->users->findById((int) $admin['id'])['last_login_at']);
    }

    public function testWrongPasswordAndSecondFirstAdminAreRejected(): void
    {
        $this->auth->createFirstAdmin('Yousef', 'yousef@example.com', 'strong-password-123', 'strong-password-123');

        self::assertNull($this->auth->attempt('yousef@example.com', 'wrong-password'));
        self::assertNull($this->auth->attempt('missing@example.com', 'strong-password-123'));

        $this->expectException(InvalidArgumentException::class);
        $this->auth->createFirstAdmin('Other', 'other@example.com', 'strong-password-456', 'strong-password-456');
    }

    public function testWeakPasswordAndMismatchedConfirmationAreRejected(): void
    {
        try {
            $this->auth->createFirstAdmin('Yousef', 'yousef@example.com', 'short', 'short');
            self::fail('Weak password was accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, $this->users->countAll());
        }

        $this->expectException(InvalidArgumentException::class);
        $this->auth->createFirstAdmin('Yousef', 'yousef@example.com', 'strong-password-123', 'different-password');
    }

    public function testProjectCountComesFromDatabase(): void
    {
        $admin = $this->auth->createFirstAdmin('Yousef', 'yousef@example.com', 'strong-password-123', 'strong-password-123');
        $projects = new Project(Database::connection(['connection' => 'sqlite', 'database' => ':memory:']));

        self::assertSame(0, $projects->countForUser((int) $admin['id'], true));
    }
}
