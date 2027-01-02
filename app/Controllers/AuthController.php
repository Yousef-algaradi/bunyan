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
use App\Services\LoginThrottle;
use InvalidArgumentException;
use PDOException;

final class AuthController
{
    /** @param array<string,mixed> $config */
    public function __construct(private array $config, private string $basePath)
    {
    }

    public function login(): void
    {
        if (!empty($_SESSION['user_id'])) {
            View::redirect($this->basePath, '/builder');
        }
        try {
            $pdo = Database::connection($this->config['database']);
            $migrator = new Migrator($this->config['database']);
            if (!$migrator->tableExists($pdo, 'users') || !$migrator->tableExists($pdo, 'roles') || (new User($pdo))->countAll() === 0) {
                View::redirect($this->basePath, '/setup');
            }
        } catch (PDOException) {
            View::redirect($this->basePath, '/setup');
        }
        View::render('auth/login', [
            'basePath' => $this->basePath,
            'title' => 'تسجيل الدخول | بُنيان',
            'error' => Session::pullFlash('error'),
            'success' => Session::pullFlash('success'),
            'old' => Session::pullOldInput(),
            'csrfToken' => Session::csrfToken(),
            'allowRegistration' => (bool) ($this->config['allow_registration'] ?? true),
        ], 'layouts/auth');
    }

    public function register(): void
    {
        if (!empty($_SESSION['user_id'])) {
            View::redirect($this->basePath, '/builder');
        }
        if (empty($this->config['allow_registration'])) {
            Session::flash('error', 'إنشاء الحسابات العامة مغلق في هذا النظام. تواصل مع المدير لإنشاء حسابك.');
            View::redirect($this->basePath, '/login');
        }
        $this->ensureReady();
        View::render('auth/register', [
            'basePath' => $this->basePath,
            'title' => 'إنشاء حساب | بُنيان',
            'error' => Session::pullFlash('error'),
            'success' => Session::pullFlash('success'),
            'old' => Session::pullOldInput(),
            'csrfToken' => Session::csrfToken(),
        ], 'layouts/auth');
    }

    public function storeRegister(): void
    {
        if (!Session::validateCsrf($_POST['_csrf_token'] ?? null)) {
            Session::flashOldInput($_POST);
            Session::flash('error', 'انتهت صلاحية النموذج. حاول مرة أخرى.');
            View::redirect($this->basePath, '/register');
        }
        if (empty($this->config['allow_registration'])) {
            Session::flash('error', 'إنشاء الحسابات العامة مغلق في هذا النظام. تواصل مع المدير لإنشاء حسابك.');
            View::redirect($this->basePath, '/login');
        }
        $this->ensureReady();
        try {
            $pdo = Database::connection($this->config['database']);
            $throttle = new LoginThrottle($pdo);
            if ($throttle->registerLocked(LoginThrottle::clientIp())) {
                Session::flashOldInput($_POST);
                Session::flash('error', 'محاولات إنشاء حسابات كثيرة من هذا الاتصال. انتظر ثم حاول مرة أخرى.');
                View::redirect($this->basePath, '/register');
            }
            $throttle->recordRegistration(LoginThrottle::clientIp());
            $user = (new AuthService(new User($pdo), new ActivityLog($pdo)))->register(
                (string) ($_POST['name'] ?? ''),
                (string) ($_POST['email'] ?? ''),
                (string) ($_POST['password'] ?? ''),
                (string) ($_POST['password_confirmation'] ?? '')
            );
        } catch (InvalidArgumentException $e) {
            Session::flashOldInput($_POST);
            Session::flash('error', $e->getMessage());
            View::redirect($this->basePath, '/register');
        } catch (PDOException) {
            Session::flashOldInput($_POST);
            Session::flash('error', 'تعذر إنشاء الحساب الآن. راجع تشغيل MySQL ثم حاول مرة أخرى.');
            View::redirect($this->basePath, '/register');
        }
        Session::regenerate();
        Session::rotateCsrf();
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['session_version'] = (new User($pdo))->sessionState((int) $user['id'])['session_version'];
        Session::flash('success', 'تم إنشاء حسابك بدور مالك مشروع. أهلاً بك في بُنيان.');
        View::redirect($this->basePath, '/builder');
    }

    private function ensureReady(): void
    {
        try {
            $pdo = Database::connection($this->config['database']);
            $migrator = new Migrator($this->config['database']);
            if (!$migrator->tableExists($pdo, 'users') || !$migrator->tableExists($pdo, 'roles') || (new User($pdo))->countAll() === 0) {
                View::redirect($this->basePath, '/setup');
            }
        } catch (PDOException) {
            View::redirect($this->basePath, '/setup');
        }
    }

    public function authenticate(): void
    {
        if (!Session::validateCsrf($_POST['_csrf_token'] ?? null)) {
            Session::flashOldInput($_POST);
            Session::flash('error', 'انتهت صلاحية النموذج. حاول مرة أخرى.');
            View::redirect($this->basePath, '/login');
        }
        $lockedUntil = (int) ($_SESSION['login_locked_until'] ?? 0);
        if ($lockedUntil > time()) {
            Session::flashOldInput($_POST);
            Session::flash('error', 'محاولات كثيرة. انتظر قليلاً ثم حاول مرة أخرى.');
            View::redirect($this->basePath, '/login');
        }
        $email = (string) ($_POST['email'] ?? '');
        $throttle = null;
        try {
            $pdo = Database::connection($this->config['database']);
            $throttle = new LoginThrottle($pdo);
            if ($throttle->loginLocked($email, LoginThrottle::clientIp())) {
                Session::flashOldInput($_POST);
                Session::flash('error', 'محاولات دخول كثيرة لهذا الحساب. انتظر 15 دقيقة ثم حاول مرة أخرى.');
                View::redirect($this->basePath, '/login');
            }
            $user = (new AuthService(new User($pdo), new ActivityLog($pdo)))->attempt(
                $email,
                (string) ($_POST['password'] ?? '')
            );
        } catch (PDOException) {
            $user = null;
        }
        if ($user === null) {
            $throttle?->recordLoginFailure($email, LoginThrottle::clientIp());
            $_SESSION['login_attempts'] = (int) ($_SESSION['login_attempts'] ?? 0) + 1;
            if ((int) $_SESSION['login_attempts'] >= 5) {
                $_SESSION['login_locked_until'] = time() + 300;
                $_SESSION['login_attempts'] = 0;
            }
            Session::flashOldInput($_POST);
            Session::flash('error', 'البريد الإلكتروني أو كلمة المرور غير صحيحة.');
            View::redirect($this->basePath, '/login');
        }
        $throttle?->clearLoginFailures($email, LoginThrottle::clientIp());
        unset($_SESSION['login_attempts'], $_SESSION['login_locked_until']);
        Session::regenerate();
        Session::rotateCsrf();
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['session_version'] = isset($pdo)
            ? (new User($pdo))->sessionState((int) $user['id'])['session_version'] : 1;
        View::redirect($this->basePath, '/builder');
    }

    public function logout(): void
    {
        if (Session::validateCsrf($_POST['_csrf_token'] ?? null)) {
            $userId = (int) ($_SESSION['user_id'] ?? 0);
            if ($userId > 0) {
                try {
                    $pdo = Database::connection($this->config['database']);
                    (new ActivityLog($pdo))->record($userId, 'auth.logout', 'user', $userId);
                } catch (PDOException) {
                }
            }
            Session::destroy();
        }
        View::redirect($this->basePath, '/login');
    }
}
