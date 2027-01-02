<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Migrator;
use App\Core\Session;
use App\Core\View;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\AuthService;
use InvalidArgumentException;
use PDOException;

final class SetupController
{
    /** @param array<string,mixed> $config */
    public function __construct(private array $config, private string $basePath)
    {
    }

    public function index(): void
    {
        $state = $this->state();
        if ($state === 'ready' && !$this->isAdminSession()) {
            View::redirect($this->basePath, '/login');
        }
        View::render('auth/setup', [
            'basePath' => $this->basePath,
            'title' => 'تهيئة بُنيان',
            'state' => $state,
            'error' => Session::pullFlash('error'),
            'success' => Session::pullFlash('success'),
            'old' => Session::pullOldInput(),
            'csrfToken' => Session::csrfToken(),
            'databaseName' => (string) $this->config['database']['database'],
        ], 'layouts/auth');
    }

    public function store(): void
    {
        if (!Session::validateCsrf($_POST['_csrf_token'] ?? null)) {
            Session::flashOldInput($_POST);
            Session::flash('error', 'انتهت صلاحية النموذج. حاول مرة أخرى.');
            View::redirect($this->basePath, '/setup');
        }
        $action = (string) ($_POST['action'] ?? '');
        $state = $this->state();
        // After first setup the page is locked: applying pending migrations
        // (the upgrade path) requires a signed-in administrator session, and
        // creating an admin is only possible before any user exists.
        if ($state === 'ready' && !$this->isAdminSession()) {
            View::redirect($this->basePath, '/login');
        }
        if ($action === 'create_admin' && $state !== 'needs_admin') {
            Session::flash('error', 'تم إنشاء الحساب الأول بالفعل.');
            View::redirect($this->basePath, '/login');
        }
        try {
            if ($action === 'migrate') {
                (new Migrator($this->config['database']))->migrate();
                Session::flash('success', 'تم تجهيز قاعدة البيانات. أنشئ حساب المدير الآن.');
            } elseif ($action === 'create_admin') {
                $pdo = Database::connection($this->config['database']);
                $auth = new AuthService(new User($pdo), new ActivityLog($pdo));
                $user = $auth->createFirstAdmin(
                    (string) ($_POST['name'] ?? ''),
                    (string) ($_POST['email'] ?? ''),
                    (string) ($_POST['password'] ?? ''),
                    (string) ($_POST['password_confirmation'] ?? '')
                );
                Session::regenerate();
                Session::rotateCsrf();
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['session_version'] = (new User($pdo))->sessionState((int) $user['id'])['session_version'];
                View::redirect($this->basePath, '/builder');
            }
        } catch (InvalidArgumentException|PDOException $e) {
            Session::flashOldInput($_POST);
            Session::flash('error', $e instanceof InvalidArgumentException ? $e->getMessage() : 'تعذر الاتصال بقاعدة البيانات. راجع إعدادات .env وتشغيل MySQL في XAMPP.');
        }
        View::redirect($this->basePath, '/setup');
    }

    private function isAdminSession(): bool
    {
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) {
            return false;
        }
        try {
            $pdo = Database::connection($this->config['database']);
            $user = (new User($pdo))->findById($userId);
            return is_array($user)
                && (int) $user['is_active'] === 1
                && User::normalizeRole((string) ($user['role_slug'] ?? $user['role'] ?? '')) === 'administrator';
        } catch (PDOException) {
            return false;
        }
    }

    private function state(): string
    {
        try {
            $pdo = Database::connection($this->config['database']);
            $migrator = new Migrator($this->config['database']);
            if (!$migrator->tableExists($pdo, 'users') || !$migrator->tableExists($pdo, 'roles') || !$migrator->tableExists($pdo, 'activity_logs')) {
                return 'needs_migration';
            }
            return (new User($pdo))->countAll() === 0 ? 'needs_admin' : 'ready';
        } catch (PDOException $e) {
            return self::classifyDatabaseError($e, (string) ($this->config['database']['connection'] ?? 'mysql'));
        }
    }

    /**
     * A missing MySQL database (error 1049) is the normal first-run state:
     * the setup button creates it. Only a failure to reach/authenticate to
     * the server itself is "unavailable".
     */
    public static function classifyDatabaseError(PDOException $e, string $driver): string
    {
        if ($driver === 'mysql' && self::isUnknownDatabase($e)) {
            return 'needs_migration';
        }
        return 'database_unavailable';
    }

    private static function isUnknownDatabase(PDOException $e): bool
    {
        $driverCode = $e->errorInfo[1] ?? null;
        return $driverCode === 1049
            || (string) $e->getCode() === '1049'
            || str_contains($e->getMessage(), 'Unknown database');
    }
}
