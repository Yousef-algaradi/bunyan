<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Core\Migrator;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\AdminUserService;
use App\Services\AuthService;
use App\Services\AuthorizationService;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;

final class Phase1UsersTest extends TestCase
{
    private PDO $pdo;
    private User $users;
    private ActivityLog $activity;
    private AuthService $auth;
    private AuthorizationService $authorization;
    private AdminUserService $adminUsers;

    protected function setUp(): void
    {
        Database::reset();
        $config = ['connection' => 'sqlite', 'database' => ':memory:'];
        (new Migrator($config))->migrate();
        $this->pdo = Database::connection($config);
        $this->users = new User($this->pdo);
        $this->activity = new ActivityLog($this->pdo);
        $this->auth = new AuthService($this->users, $this->activity);
        $this->authorization = new AuthorizationService($this->pdo);
        $this->adminUsers = new AdminUserService($this->users, $this->activity);
    }

    protected function tearDown(): void
    {
        Database::reset();
    }

    public function testRolesAndPermissionsAreSeeded(): void
    {
        $roles = array_column($this->authorization->allRoles(), 'slug');
        self::assertSame(['administrator', 'project_owner', 'engineer'], $roles);
        self::assertSame(['مدير النظام', 'مالك مشروع', 'مهندس'], array_column($this->authorization->allRoles(), 'name'));

        $admin = $this->auth->createFirstAdmin('Admin', 'admin@example.com', 'strong-password-123', 'strong-password-123');
        self::assertSame('administrator', $admin['role_slug']);
        self::assertTrue($this->authorization->userCan((int) $admin['id'], 'users.manage'));
        self::assertTrue($this->authorization->userCan((int) $admin['id'], 'users.reset_password'));

        $owner = $this->auth->register('Owner', 'owner@example.com', 'strong-password-456', 'strong-password-456');
        self::assertSame('project_owner', $owner['role_slug']);
        self::assertSame('client', $owner['role']); // legacy column stays in sync
        self::assertTrue($this->authorization->userCan((int) $owner['id'], 'dashboard.view'));
        self::assertFalse($this->authorization->userCan((int) $owner['id'], 'users.view'));
        self::assertFalse($this->authorization->userCan((int) $owner['id'], 'users.manage'));
    }

    public function testRegisterRejectsDuplicateEmailAndInvalidInput(): void
    {
        $this->auth->createFirstAdmin('Admin', 'admin@example.com', 'strong-password-123', 'strong-password-123');
        $this->auth->register('Owner', 'owner@example.com', 'strong-password-456', 'strong-password-456');

        try {
            $this->auth->register('Copy', 'OWNER@example.com', 'strong-password-789', 'strong-password-789');
            self::fail('Duplicate email was accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(2, $this->users->countAll());
        }

        $this->expectException(InvalidArgumentException::class);
        $this->auth->register('Bad', 'not-an-email', 'strong-password-789', 'strong-password-789');
    }

    public function testProfileUpdateAndPasswordChange(): void
    {
        $this->auth->createFirstAdmin('Admin', 'admin@example.com', 'strong-password-123', 'strong-password-123');
        $owner = $this->auth->register('Owner', 'owner@example.com', 'strong-password-456', 'strong-password-456');

        $updated = $this->auth->updateProfile((int) $owner['id'], 'Owner Updated', 'owner2@example.com', 'strong-password-456');
        self::assertSame('Owner Updated', $updated['name']);
        self::assertSame('owner2@example.com', $updated['email']);
        self::assertSame(1, $this->activity->countForAction('profile.updated', (int) $owner['id']));

        try {
            $this->auth->updateProfile((int) $owner['id'], 'Owner', 'admin@example.com', 'strong-password-456');
            self::fail('Duplicate profile email was accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame('owner2@example.com', $this->users->findById((int) $owner['id'])['email']);
        }

        try {
            $this->auth->changePassword((int) $owner['id'], 'wrong-current', 'new-strong-password', 'new-strong-password');
            self::fail('Wrong current password was accepted.');
        } catch (InvalidArgumentException) {
            self::assertNotNull($this->auth->attempt('owner2@example.com', 'strong-password-456'));
        }

        $this->auth->changePassword((int) $owner['id'], 'strong-password-456', 'new-strong-password', 'new-strong-password');
        self::assertNull($this->auth->attempt('owner2@example.com', 'strong-password-456'));
        self::assertNotNull($this->auth->attempt('owner2@example.com', 'new-strong-password'));
        self::assertSame(1, $this->activity->countForAction('profile.password_changed', (int) $owner['id']));
    }

    public function testAdminResetRoleAndStatusWithGuards(): void
    {
        $admin = $this->auth->createFirstAdmin('Admin', 'admin@example.com', 'strong-password-123', 'strong-password-123');
        $owner = $this->auth->register('Owner', 'owner@example.com', 'strong-password-456', 'strong-password-456');
        $adminId = (int) $admin['id'];
        $ownerId = (int) $owner['id'];

        $this->adminUsers->resetPassword($adminId, $ownerId, 'reset-strong-password', 'reset-strong-password', 'strong-password-123');
        self::assertNull($this->auth->attempt('owner@example.com', 'strong-password-456'));
        self::assertNotNull($this->auth->attempt('owner@example.com', 'reset-strong-password'));
        self::assertSame(1, $this->activity->countForAction('admin.password_reset', $adminId));

        $this->adminUsers->changeRole($adminId, $ownerId, 'engineer');
        self::assertSame('engineer', $this->users->findById($ownerId)['role_slug']);
        self::assertTrue($this->authorization->userHasRole($ownerId, 'engineer'));
        self::assertFalse($this->authorization->userCan($ownerId, 'projects.create'));
        self::assertSame(1, $this->activity->countForAction('admin.role_changed', $adminId));

        $this->adminUsers->setActive($adminId, $ownerId, false);
        self::assertNull($this->auth->attempt('owner@example.com', 'reset-strong-password'));
        $this->adminUsers->setActive($adminId, $ownerId, true);
        self::assertNotNull($this->auth->attempt('owner@example.com', 'reset-strong-password'));

        // Guards: cannot disable self, cannot demote or disable the last active administrator.
        foreach ([
            fn () => $this->adminUsers->setActive($adminId, $adminId, false),
            fn () => $this->adminUsers->changeRole($adminId, $adminId, 'project_owner'),
        ] as $guarded) {
            try {
                $guarded();
                self::fail('Guarded admin operation was accepted.');
            } catch (InvalidArgumentException) {
                self::assertSame('administrator', $this->users->findById($adminId)['role_slug']);
                self::assertSame(1, (int) $this->users->findById($adminId)['is_active']);
            }
        }

        // With a second administrator, demotion becomes allowed.
        $this->adminUsers->changeRole($adminId, $ownerId, 'administrator');
        $this->adminUsers->changeRole($adminId, $adminId, 'project_owner');
        self::assertSame('project_owner', $this->users->findById($adminId)['role_slug']);
    }

    public function testActivityLogRecordsLoginAndRegistration(): void
    {
        $admin = $this->auth->createFirstAdmin('Admin', 'admin@example.com', 'strong-password-123', 'strong-password-123');
        $owner = $this->auth->register('Owner', 'owner@example.com', 'strong-password-456', 'strong-password-456');
        $this->auth->attempt('owner@example.com', 'strong-password-456');

        self::assertSame(1, $this->activity->countForAction('auth.setup_admin_created', (int) $admin['id']));
        self::assertSame(1, $this->activity->countForAction('auth.registered', (int) $owner['id']));
        self::assertSame(1, $this->activity->countForAction('auth.login', (int) $owner['id']));
        $recent = $this->activity->recent(3);
        self::assertCount(3, $recent);
        self::assertSame('auth.login', $recent[0]['action']);
    }

    public function testLegacyUsersAreMappedToNewRolesByMigration002(): void
    {
        Database::reset();
        $config = ['connection' => 'sqlite', 'database' => ':memory:'];
        $pdo = Database::connection($config);
        // Apply only migration 001, insert legacy users, then run the full migrator.
        $sql001 = (string) file_get_contents(dirname(__DIR__) . '/database/migrations/001_initial_schema.sqlite.sql');
        foreach (array_filter(array_map('trim', explode(';', $sql001))) as $statement) {
            $pdo->exec($statement);
        }
        $pdo->exec('CREATE TABLE schema_migrations (id INTEGER PRIMARY KEY AUTOINCREMENT, migration VARCHAR(190) NOT NULL UNIQUE, applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
        $pdo->exec("INSERT INTO schema_migrations (migration) VALUES ('001_initial_schema.sqlite.sql')");
        $insert = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (:name, :email, :hash, :role)');
        $hash = password_hash('strong-password-123', PASSWORD_DEFAULT);
        $insert->execute(['name' => 'Legacy Admin', 'email' => 'la@example.com', 'hash' => $hash, 'role' => 'admin']);
        $insert->execute(['name' => 'Legacy Client', 'email' => 'lc@example.com', 'hash' => $hash, 'role' => 'client']);
        $insert->execute(['name' => 'Legacy Engineer', 'email' => 'le@example.com', 'hash' => $hash, 'role' => 'engineer']);

        $applied = (new Migrator($config))->migrate();
        self::assertSame(['002_roles_permissions_activity.sqlite.sql', '003_fix_role_permission_names.sqlite.sql', '004_projects_materials_finance.sqlite.sql', '005_floor_plans.sqlite.sql', '006_calculations_boq.sqlite.sql', '007_documents_reports_analytics.sqlite.sql', '008_journey_needs_design.sqlite.sql', '009_login_throttle.sqlite.sql', '010_builder_market_prices.sqlite.sql'], $applied);

        $users = new User($pdo);
        self::assertSame('administrator', $users->findByEmail('la@example.com')['role_slug']);
        self::assertSame('project_owner', $users->findByEmail('lc@example.com')['role_slug']);
        self::assertSame('engineer', $users->findByEmail('le@example.com')['role_slug']);
        // Running again applies nothing and does not duplicate roles.
        self::assertSame([], (new Migrator($config))->migrate());
        self::assertSame(3, (int) $pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn());
    }
}
