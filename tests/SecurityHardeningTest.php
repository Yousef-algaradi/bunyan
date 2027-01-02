<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Core\Migrator;
use App\Models\ProjectDocument;
use App\Models\User;
use App\Services\AuthService;
use App\Services\DocumentService;
use App\Services\ExcelExportService;
use App\Services\AdminUserService;
use App\Services\AuthorizationService;
use App\Services\LoginThrottle;
use App\Services\ProjectService;
use App\Models\Finance;
use App\Models\Project;
use InvalidArgumentException;
use PDO;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\TestCase;

/**
 * Regression tests for the pre-public-hosting security audit fixes:
 * server-side login throttling, first-admin claim lock, password length
 * ceiling, Excel/CSV formula injection guards.
 */
final class SecurityHardeningTest extends TestCase
{
    private PDO $pdo;
    private string $tmpDir;

    protected function setUp(): void
    {
        Database::reset();
        $config = ['connection' => 'sqlite', 'database' => ':memory:'];
        (new Migrator($config))->migrate();
        $this->pdo = Database::connection($config);
        $this->tmpDir = sys_get_temp_dir() . '/bunyan-security-' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir, 0775, true);
    }

    protected function tearDown(): void
    {
        Database::reset();
        foreach (glob($this->tmpDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tmpDir);
    }

    public function testLoginThrottleLocksServerSideAndClearsOnSuccess(): void
    {
        $throttle = new LoginThrottle($this->pdo);
        self::assertFalse($throttle->loginLocked('a@example.com', '1.2.3.4'));
        for ($i = 0; $i < LoginThrottle::MAX_FAILURES; $i++) {
            $throttle->recordLoginFailure('a@example.com', '1.2.3.4');
        }
        // Locked for that email+IP even with a fresh session cookie.
        self::assertTrue($throttle->loginLocked('a@example.com', '1.2.3.4'));
        // A different IP or account is not locked.
        self::assertFalse($throttle->loginLocked('a@example.com', '5.6.7.8'));
        self::assertFalse($throttle->loginLocked('b@example.com', '1.2.3.4'));
        // No raw email/IP is stored, only hashes.
        $keys = $this->pdo->query('SELECT throttle_key FROM login_attempts')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($keys as $key) {
            self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $key);
        }
        $throttle->clearLoginFailures('a@example.com', '1.2.3.4');
        self::assertFalse($throttle->loginLocked('a@example.com', '1.2.3.4'));
    }

    public function testRegistrationThrottlePerIp(): void
    {
        $throttle = new LoginThrottle($this->pdo);
        for ($i = 0; $i < LoginThrottle::REGISTER_MAX; $i++) {
            self::assertFalse($throttle->registerLocked('9.9.9.9'));
            $throttle->recordRegistration('9.9.9.9');
        }
        self::assertTrue($throttle->registerLocked('9.9.9.9'));
        self::assertFalse($throttle->registerLocked('8.8.8.8'));
    }

    public function testFirstAdminSlotCanBeClaimedOnlyOnce(): void
    {
        $users = new User($this->pdo);
        self::assertTrue($users->claimFirstAdminSlot());
        self::assertFalse($users->claimFirstAdminSlot());
        $users->releaseFirstAdminSlot();
        self::assertTrue($users->claimFirstAdminSlot());
    }

    public function testOverlongPasswordIsRejected(): void
    {
        $auth = new AuthService(new User($this->pdo));
        $long = str_repeat('a', 129);
        $this->expectException(InvalidArgumentException::class);
        $auth->register('Yousef', 'y@example.com', $long, $long);
    }

    public function testExcelExportWritesUserTextAsStringNotFormula(): void
    {
        $report = [
            'project' => ['id' => 1, 'name' => '=cmd|calc', 'base_currency' => 'YER'],
            'generated_at' => '2027-01-01',
            'finance' => ['planned' => 0, 'actual' => 0, 'remaining' => 0, 'progress' => 0],
            'cost' => ['total_converted' => 0, 'budget_difference' => null, 'incomplete_count' => 0],
            'boq_items' => [[
                'name' => '=HYPERLINK("http://evil.example","x")', 'description' => '', 'stage_name' => '',
                'category' => 'materials', 'unit' => 'حبة', 'quantity' => 1, 'unit_price' => 10, 'currency' => 'YER',
                'total_amount' => 10, 'converted_amount' => 10,
            ]],
            'documents_count' => 0,
            'buildings' => [], 'plans' => [], 'calculation' => null,
            'stages' => [], 'budgets' => [], 'expenses' => [], 'purchases' => [],
        ];
        $binary = (new ExcelExportService())->export('boq', $report, []);
        $path = $this->tmpDir . '/export.xlsx';
        file_put_contents($path, $binary);
        $sheet = IOFactory::load($path)->getActiveSheet();
        $foundFormula = false;
        $foundText = false;
        foreach ($sheet->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                if ($cell->getDataType() === 'f') {
                    $foundFormula = true;
                }
                if (str_contains((string) $cell->getValue(), 'HYPERLINK')) {
                    $foundText = true;
                }
            }
        }
        self::assertTrue($foundText, 'النص يجب أن يبقى ظاهراً كقيمة');
        self::assertFalse($foundFormula, 'لا يجوز أن تتحول خلية نصية إلى صيغة');
    }

    public function testPasswordResetInvalidatesSessionsAndForcesChange(): void
    {
        $auth = new AuthService(new User($this->pdo));
        $admin = $auth->createFirstAdmin('Admin', 'admin@example.com', 'strong-password-123', 'strong-password-123');
        $owner = $auth->register('Owner', 'owner@example.com', 'strong-password-456', 'strong-password-456');
        $users = new User($this->pdo);
        $before = $users->sessionState((int) $owner['id']);
        self::assertFalse($before['must_change_password']);

        // Wrong admin step-up password is refused.
        try {
            (new AdminUserService($users))->resetPassword(
                (int) $admin['id'], (int) $owner['id'], 'reset-strong-password', 'reset-strong-password', 'wrong-admin-pass'
            );
            self::fail('كان يجب رفض إعادة التعيين دون كلمة مرور المدير');
        } catch (InvalidArgumentException) {
        }

        (new AdminUserService($users))->resetPassword(
            (int) $admin['id'], (int) $owner['id'], 'reset-strong-password', 'reset-strong-password', 'strong-password-123'
        );
        $after = $users->sessionState((int) $owner['id']);
        self::assertGreaterThan($before['session_version'], $after['session_version']);
        self::assertTrue($after['must_change_password']);

        // Changing the password clears the flag and bumps again.
        $auth->changePassword((int) $owner['id'], 'reset-strong-password', 'final-strong-password', 'final-strong-password');
        $final = $users->sessionState((int) $owner['id']);
        self::assertGreaterThan($after['session_version'], $final['session_version']);
        self::assertFalse($final['must_change_password']);
    }

    public function testAuthorizationFailsClosedForRestrictedRole(): void
    {
        $auth = new AuthService(new User($this->pdo));
        $auth->createFirstAdmin('Admin', 'admin@example.com', 'strong-password-123', 'strong-password-123');
        $owner = $auth->register('Owner', 'owner@example.com', 'strong-password-456', 'strong-password-456');
        $authorization = new AuthorizationService($this->pdo);
        self::assertNotSame([], $authorization->permissionsForUser((int) $owner['id']));
        // Strip every permission from the owner's role: result must be empty,
        // not the legacy project-owner defaults.
        $this->pdo->exec(
            "DELETE FROM role_permissions WHERE role_id = (SELECT id FROM roles WHERE slug = 'project_owner')"
        );
        self::assertSame([], $authorization->permissionsForUser((int) $owner['id']));
    }

    public function testAssignedEngineerMustBeActiveEngineer(): void
    {
        $auth = new AuthService(new User($this->pdo));
        $admin = $auth->createFirstAdmin('Admin', 'admin@example.com', 'strong-password-123', 'strong-password-123');
        $service = new ProjectService($this->pdo, new Project($this->pdo), new Finance($this->pdo));
        try {
            $service->validate(['name' => 'منزل', 'assigned_engineer_id' => (int) $admin['id']]);
            self::fail('كان يجب رفض إسناد غير مهندس');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('المهندس', $e->getMessage());
        }
        $data = $service->validate(['name' => 'منزل']);
        self::assertNull($data['assigned_engineer_id']);
    }

    public function testFormulaCsvUploadIsRejected(): void
    {
        $service = new DocumentService(new ProjectDocument($this->pdo), $this->tmpDir);
        $csv = $this->tmpDir . '/evil.csv';
        file_put_contents($csv, "name,amount\n=cmd|calc,10\n");
        try {
            $service->validate(['error' => UPLOAD_ERR_OK, 'tmp_name' => $csv, 'name' => 'evil.csv']);
            self::fail('كان يجب رفض CSV بصيغ تنفيذية');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('صيغ', $e->getMessage());
        }
        $ok = $this->tmpDir . '/ok.csv';
        file_put_contents($ok, "name,amount\ncement,10\n");
        $meta = $service->validate(['error' => UPLOAD_ERR_OK, 'tmp_name' => $ok, 'name' => 'ok.csv']);
        self::assertSame('csv', $meta['extension']);
    }
}
