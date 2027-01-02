<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Session;
use App\Core\View;
use App\Middleware\AuthMiddleware;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\AuthService;
use InvalidArgumentException;
use PDOException;

final class ProfileController
{
    /** @param array<string,mixed> $config */
    public function __construct(private array $config, private string $basePath)
    {
    }

    public function index(): void
    {
        $pdo = Database::connection($this->config['database']);
        $user = (new AuthMiddleware(new User($pdo), $this->basePath, $pdo))->requirePermission('profile.manage');
        View::render('profile/index', [
            'basePath' => $this->basePath,
            'title' => 'الملف الشخصي | بُنيان',
            'currentPath' => '/profile',
            'user' => $user,
            'csrfToken' => Session::csrfToken(),
            'success' => Session::pullFlash('success'),
            'error' => Session::pullFlash('error'),
        ]);
    }

    public function update(): void
    {
        $pdo = Database::connection($this->config['database']);
        $user = (new AuthMiddleware(new User($pdo), $this->basePath, $pdo))->requirePermission('profile.manage');
        if (!Session::validateCsrf($_POST['_csrf_token'] ?? null)) {
            Session::flash('error', 'انتهت صلاحية النموذج. حاول مرة أخرى.');
            View::redirect($this->basePath, '/profile');
        }
        try {
            (new AuthService(new User($pdo), new ActivityLog($pdo)))->updateProfile(
                (int) $user['id'],
                (string) ($_POST['name'] ?? ''),
                (string) ($_POST['email'] ?? ''),
                isset($_POST['current_password']) ? (string) $_POST['current_password'] : null
            );
            Session::flash('success', 'تم حفظ الملف الشخصي.');
        } catch (InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
        } catch (PDOException) {
            Session::flash('error', 'تعذر حفظ الملف الشخصي الآن.');
        }
        View::redirect($this->basePath, '/profile');
    }

    public function changePassword(): void
    {
        $pdo = Database::connection($this->config['database']);
        $user = (new AuthMiddleware(new User($pdo), $this->basePath, $pdo))->requirePermission('profile.manage');
        if (!Session::validateCsrf($_POST['_csrf_token'] ?? null)) {
            Session::flash('error', 'انتهت صلاحية النموذج. حاول مرة أخرى.');
            View::redirect($this->basePath, '/profile');
        }
        try {
            (new AuthService(new User($pdo), new ActivityLog($pdo)))->changePassword(
                (int) $user['id'],
                (string) ($_POST['current_password'] ?? ''),
                (string) ($_POST['new_password'] ?? ''),
                (string) ($_POST['new_password_confirmation'] ?? '')
            );
            Session::regenerate();
            Session::rotateCsrf();
            $_SESSION['session_version'] = (new User($pdo))->sessionState((int) $user['id'])['session_version'];
            Session::flash('success', 'تم تغيير كلمة المرور بنجاح، وأُلغيت جلساتك الأخرى.');
        } catch (InvalidArgumentException $e) {
            Session::flash('error', $e->getMessage());
        } catch (PDOException) {
            Session::flash('error', 'تعذر تغيير كلمة المرور الآن.');
        }
        View::redirect($this->basePath, '/profile');
    }
}
