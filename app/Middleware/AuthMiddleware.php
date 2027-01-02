<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Session;
use App\Core\View;
use App\Models\User;
use App\Services\AuthorizationService;
use PDO;

final class AuthMiddleware
{
    private ?AuthorizationService $authorization;

    public function __construct(private User $users, private string $basePath, ?PDO $pdo = null)
    {
        $this->authorization = $pdo !== null ? new AuthorizationService($pdo) : null;
    }

    /** @return array<string,mixed> */
    public function requireAuth(): array
    {
        $id = (int) ($_SESSION['user_id'] ?? 0);
        $user = $id > 0 ? $this->users->findById($id) : null;
        if ($user === null || (int) $user['is_active'] !== 1) {
            unset($_SESSION['user_id'], $_SESSION['session_version']);
            View::redirect($this->basePath, '/login');
        }
        $state = $this->users->sessionState($id);
        $sessionVersion = (int) ($_SESSION['session_version'] ?? 0);
        if ($sessionVersion === 0) {
            // Session created before this hardening shipped; adopt current.
            $_SESSION['session_version'] = $state['session_version'];
        } elseif ($sessionVersion !== $state['session_version']) {
            // Password changed/reset elsewhere: this session is revoked.
            Session::destroy();
            View::redirect($this->basePath, '/login');
        }
        if ($state['must_change_password']) {
            $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
            if (!str_ends_with($path, '/profile') && !str_ends_with($path, '/profile/password')
                && !str_ends_with($path, '/logout')) {
                Session::flash('error', 'عيّن المدير كلمة مرور مؤقتة لحسابك. غيّرها الآن من ملفك الشخصي.');
                View::redirect($this->basePath, '/profile');
            }
        }
        if ($this->authorization !== null) {
            $user['roles'] = $this->authorization->rolesForUser((int) $user['id']);
            $user['permissions'] = $this->authorization->permissionsForUser((int) $user['id']);
        }
        return $user;
    }

    /** @param string[] $roles @return array<string,mixed> */
    public function requireRole(array $roles): array
    {
        $user = $this->requireAuth();
        $normalized = array_map(static fn (string $role): string => User::normalizeRole($role), $roles);
        $userRoles = $user['roles'] ?? [User::normalizeRole((string) ($user['role_slug'] ?? $user['role']))];
        if (array_intersect($normalized, $userRoles) === []) {
            $this->forbidden($user);
        }
        return $user;
    }

    /** @return array<string,mixed> */
    public function requirePermission(string $permission): array
    {
        $user = $this->requireAuth();
        $permissions = $user['permissions'] ?? [];
        if (!in_array($permission, $permissions, true)) {
            $this->forbidden($user);
        }
        return $user;
    }

    /** @param array<string,mixed> $user */
    private function forbidden(array $user): never
    {
        http_response_code(403);
        View::render('errors/403', [
            'basePath' => $this->basePath,
            'title' => 'غير مصرح | بُنيان',
            'user' => $user,
            'csrfToken' => Session::csrfToken(),
            'currentPath' => '/forbidden',
        ]);
        exit;
    }
}
