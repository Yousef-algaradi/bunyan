<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use PDO;

final class AuthorizationService
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return string[] */
    public function rolesForUser(int $userId): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT r.slug FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = :user_id ORDER BY r.slug'
            );
            $stmt->execute(['user_id' => $userId]);
            $roles = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
            if ($roles !== []) {
                return $roles;
            }
        } catch (\PDOException) {
            // Fall through to legacy role below.
        }
        $stmt = $this->pdo->prepare('SELECT role FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $legacy = $stmt->fetchColumn();
        return is_string($legacy) ? [User::normalizeRole($legacy)] : [];
    }

    /** @return string[] */
    public function permissionsForUser(int $userId): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT DISTINCT p.slug FROM user_roles ur
                 JOIN role_permissions rp ON rp.role_id = ur.role_id
                 JOIN permissions p ON p.id = rp.permission_id
                 WHERE ur.user_id = :user_id ORDER BY p.slug'
            );
            $stmt->execute(['user_id' => $userId]);
            $permissions = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
            if ($permissions !== []) {
                return $permissions;
            }
            // Fail closed: a user who HAS role assignments but whose roles
            // grant nothing must get nothing, not the legacy defaults below.
            // Legacy defaults are only for pre-roles installs (no assignments
            // at all) or when the tables do not exist yet.
            $assigned = $this->pdo->prepare('SELECT COUNT(*) FROM user_roles WHERE user_id = :user_id');
            $assigned->execute(['user_id' => $userId]);
            if ((int) $assigned->fetchColumn() > 0) {
                return [];
            }
        } catch (\PDOException) {
            // Tables not migrated yet; fall through to legacy defaults.
        }
        $roles = $this->rolesForUser($userId);
        if (in_array('administrator', $roles, true)) {
            return ['dashboard.view', 'profile.manage', 'users.view', 'users.manage', 'users.reset_password', 'projects.view', 'projects.create', 'projects.update', 'projects.delete', 'materials.view', 'materials.manage', 'finance.view', 'finance.manage', 'exchange_rates.manage', 'plans.view', 'plans.manage', 'calculations.view', 'calculations.manage'];
        }
        if (in_array('engineer', $roles, true)) {
            return ['dashboard.view', 'profile.manage', 'projects.view', 'projects.update', 'materials.view', 'finance.view', 'plans.view', 'plans.manage', 'calculations.view', 'calculations.manage'];
        }
        return ['dashboard.view', 'profile.manage', 'projects.view', 'projects.create', 'projects.update', 'projects.delete', 'materials.view', 'materials.manage', 'finance.view', 'finance.manage', 'exchange_rates.manage', 'plans.view', 'plans.manage', 'calculations.view', 'calculations.manage'];
    }

    public function userCan(int $userId, string $permission): bool
    {
        return in_array($permission, $this->permissionsForUser($userId), true);
    }

    public function userHasRole(int $userId, string $role): bool
    {
        return in_array(User::normalizeRole($role), $this->rolesForUser($userId), true);
    }

    /** @return array<int,array<string,mixed>> */
    public function allRoles(): array
    {
        $stmt = $this->pdo->query('SELECT id, slug, name, description FROM roles ORDER BY id ASC');
        return $stmt->fetchAll() ?: [];
    }
}
