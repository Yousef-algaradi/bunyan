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
            unset($_SESSION['user_id']);
            View::redirect($this->basePath, '/login');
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
