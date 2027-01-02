<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Session;
use App\Core\View;
use App\Middleware\AuthMiddleware;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\AdminUserService;
use App\Services\AuthorizationService;
use InvalidArgumentException;
use PDOException;

final class AdminUsersController
{
    /** @param array<string,mixed> $config */
    public function __construct(private array $config, private string $basePath)
    {
    }

    public function index(): void
    {
        $pdo = Database::connection($this->config['database']);
        $users = new User($pdo);
        $user = (new AuthMiddleware($users, $this->basePath, $pdo))->requirePermission('users.view');
        $search = trim((string) ($_GET['q'] ?? ''));
        View::render('admin/users', [
            'basePath' => $this->basePath,
            'title' => 'إدارة المستخدمين | بُنيان',
            'currentPath' => '/admin/users',
            'user' => $user,
            'users' => $users->listAll($search),
            'roles' => (new AuthorizationService($pdo))->allRoles(),
            'search' => $search,
            'csrfToken' => Session::csrfToken(),
            'success' => Session::pullFlash('success'),
            'error' => Session::pullFlash('error'),
        ]);
    }

    public function resetPassword(): void
    {
        $this->handle('users.reset_password', function (AdminUserService $service, int $adminId): void {
            $service->resetPassword(
                $adminId,
                (int) ($_POST['user_id'] ?? 0),
                (string) ($_POST['new_password'] ?? ''),
                (string) ($_POST['new_password_confirmation'] ?? ''),
                (string) ($_POST['admin_current_password'] ?? '')
            );
            Session::flash('success', 'تمت إعادة تعيين كلمة مرور المستخدم. سلّمها له شخصياً واطلب منه تغييرها من ملفه.');
        });
    }

    public function changeRole(): void
    {
        $this->handle('users.manage', function (AdminUserService $service, int $adminId): void {
            $service->changeRole($adminId, (int) ($_POST['user_id'] ?? 0), (string) ($_POST['role'] ?? ''));
            Session::flash('success', 'تم تحديث دور المستخدم.');
        });
    }

    public function toggleActive(): void
    {
        $this->handle('users.manage', function (AdminUserService $service, int $adminId): void {
            $active = (string) ($_POST['active'] ?? '') === '1';
            $service->setActive($adminId, (int) ($_POST['user_id'] ?? 0), $active);
            Session::flash('success', $active ? 'تم تفعيل المستخدم.' : 'تم تعطيل المستخدم.');
        });
    }

    private function handle(string $permission, callable $action): void
    {
        $pdo = Database::connection($this->config['database']);
        $admin = (new AuthMiddleware(new User($pdo), $this->basePath, $pdo))->requirePermission($permission);
        if (!Session::validateCsrf($_POST['_csrf_token'] ?? null)) {
            Session::flash('error', 'انتهت صلاحية النموذج. حاول مرة أخرى.');
            View::redirect($this->basePath, '/admin/users');
        }
        try {
            $action(new AdminUserService(new User($pdo), new ActivityLog($pdo)), (int) $admin['id']);
        } catch (InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
        } catch (PDOException) {
            Session::flash('error', 'تعذر تنفيذ العملية الآن.');
        }
        View::redirect($this->basePath, '/admin/users');
    }
}
