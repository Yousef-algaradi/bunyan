<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use PDOException;

final class User
{
    /** Map new role slugs to the legacy users.role enum kept for backward compatibility. */
    public const LEGACY_ROLE = [
        'administrator' => 'admin',
        'project_owner' => 'client',
        'engineer' => 'engineer',
    ];

    public const ROLE_LABELS = [
        'administrator' => 'مدير النظام',
        'project_owner' => 'مالك مشروع',
        'engineer' => 'مهندس',
        'admin' => 'مدير النظام',
        'client' => 'مالك مشروع',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    public static function legacyRole(string $roleSlug): string
    {
        return self::LEGACY_ROLE[$roleSlug] ?? 'client';
    }

    public static function normalizeRole(string $role): string
    {
        return match ($role) {
            'admin', 'administrator' => 'administrator',
            'client', 'project_owner' => 'project_owner',
            'engineer' => 'engineer',
            default => $role,
        };
    }

    /**
     * Atomically claim the one-time first-admin setup slot. Uses the unique
     * throttle_key in login_attempts so two simultaneous setup requests
     * cannot both create an administrator. Returns false when already
     * claimed; fails open (true) if the table is not migrated yet.
     */
    public function claimFirstAdminSlot(): bool
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO login_attempts (throttle_key, attempts, locked_until, last_attempt_at)
                 VALUES (:key, 1, 0, :now)'
            );
            $stmt->execute(['key' => hash('sha256', 'setup|first-admin'), 'now' => time()]);
            return true;
        } catch (PDOException $e) {
            // Duplicate key (MySQL 1062 / SQLite UNIQUE) = another request
            // claimed it first. Any other error (table not migrated yet)
            // fails open so first setup is never blocked.
            $code = $e->errorInfo[1] ?? null;
            return $code !== 1062
                && !str_contains(strtolower($e->getMessage()), 'unique constraint');
        }
    }

    public function releaseFirstAdminSlot(): void
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM login_attempts WHERE throttle_key = :key');
            $stmt->execute(['key' => hash('sha256', 'setup|first-admin')]);
        } catch (PDOException) {
        }
    }

    public function countAll(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }

    public function countActive(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM users WHERE is_active = 1')->fetchColumn();
    }

    public function countActiveAdministrators(): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(DISTINCT u.id) FROM users u
             LEFT JOIN user_roles ur ON ur.user_id = u.id
             LEFT JOIN roles r ON r.id = ur.role_id
             WHERE u.is_active = 1 AND (r.slug = 'administrator' OR (r.slug IS NULL AND u.role = 'admin'))"
        );
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    private function selectSql(bool $withPassword): string
    {
        $password = $withPassword ? 'u.password_hash, ' : '';
        return "SELECT u.id, u.name, u.email, {$password}u.role, u.is_active, u.last_login_at, u.created_at, u.updated_at,
                COALESCE(r.slug, CASE u.role WHEN 'admin' THEN 'administrator' WHEN 'engineer' THEN 'engineer' ELSE 'project_owner' END) AS role_slug,
                COALESCE(r.name, CASE u.role WHEN 'admin' THEN 'مدير النظام' WHEN 'engineer' THEN 'مهندس' ELSE 'مالك مشروع' END) AS role_name
                FROM users u
                LEFT JOIN user_roles ur ON ur.user_id = u.id
                LEFT JOIN roles r ON r.id = ur.role_id";
    }

    /** @return array<string,mixed>|null */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare($this->selectSql(true) . ' WHERE u.email = :email LIMIT 1');
        $stmt->execute(['email' => mb_strtolower(trim($email))]);
        $user = $stmt->fetch();
        return is_array($user) ? $user : null;
    }

    /** @return array<string,mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare($this->selectSql(false) . ' WHERE u.id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $user = $stmt->fetch();
        return is_array($user) ? $user : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function listAll(string $search = ''): array
    {
        $sql = $this->selectSql(false);
        $params = [];
        if (trim($search) !== '') {
            $sql .= ' WHERE u.name LIKE :search ESCAPE CHAR(92) OR u.email LIKE :search ESCAPE CHAR(92)';
            $params['search'] = '%' . like_escape(trim($search)) . '%';
        }
        $sql .= ' ORDER BY u.created_at ASC, u.id ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    }

    public function emailExists(string $email, ?int $exceptId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM users WHERE email = :email';
        $params = ['email' => mb_strtolower(trim($email))];
        if ($exceptId !== null) {
            $sql .= ' AND id <> :id';
            $params['id'] = $exceptId;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function create(string $name, string $email, string $passwordHash, string $role): int
    {
        $roleSlug = self::normalizeRole($role);
        $ownTransaction = !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (:name, :email, :password_hash, :role)');
            $stmt->execute([
                'name' => trim($name),
                'email' => mb_strtolower(trim($email)),
                'password_hash' => $passwordHash,
                'role' => self::legacyRole($roleSlug),
            ]);
            $id = (int) $this->pdo->lastInsertId();
            $this->assignRole($id, $roleSlug);
            if ($ownTransaction) {
                $this->pdo->commit();
            }
            return $id;
        } catch (\Throwable $e) {
            if ($ownTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function assignRole(int $userId, string $roleSlug): void
    {
        $roleSlug = self::normalizeRole($roleSlug);
        $stmt = $this->pdo->prepare('SELECT id FROM roles WHERE slug = :slug LIMIT 1');
        $stmt->execute(['slug' => $roleSlug]);
        $roleId = $stmt->fetchColumn();
        if ($roleId === false) {
            return; // Roles table not migrated yet; legacy users.role still applies.
        }
        $delete = $this->pdo->prepare('DELETE FROM user_roles WHERE user_id = :user_id');
        $delete->execute(['user_id' => $userId]);
        $insert = $this->pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (:user_id, :role_id)');
        $insert->execute(['user_id' => $userId, 'role_id' => (int) $roleId]);
        $update = $this->pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
        $update->execute(['role' => self::legacyRole($roleSlug), 'id' => $userId]);
    }

    public function updateProfile(int $id, string $name, string $email): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET name = :name, email = :email WHERE id = :id');
        $stmt->execute(['name' => trim($name), 'email' => mb_strtolower(trim($email)), 'id' => $id]);
    }

    public function updatePassword(int $id, string $passwordHash): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
        $stmt->execute(['password_hash' => $passwordHash, 'id' => $id]);
    }

    public function passwordHashFor(int $id): ?string
    {
        $stmt = $this->pdo->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $hash = $stmt->fetchColumn();
        return is_string($hash) ? $hash : null;
    }

    /**
     * Session invalidation state. Fails open with defaults when migration
     * 009 has not been applied yet, so upgrades never lock anyone out.
     *
     * @return array{session_version:int,must_change_password:bool}
     */
    public function sessionState(int $id): array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT session_version, must_change_password FROM users WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch();
            if (is_array($row)) {
                return [
                    'session_version' => (int) $row['session_version'],
                    'must_change_password' => (int) $row['must_change_password'] === 1,
                ];
            }
        } catch (PDOException) {
        }
        return ['session_version' => 1, 'must_change_password' => false];
    }

    /** Invalidate every existing session of the user (password change/reset). */
    public function bumpSessionVersion(int $id, bool $mustChangePassword = false): void
    {
        try {
            $stmt = $this->pdo->prepare(
                'UPDATE users SET session_version = session_version + 1, must_change_password = :must WHERE id = :id'
            );
            $stmt->execute(['must' => $mustChangePassword ? 1 : 0, 'id' => $id]);
        } catch (PDOException) {
        }
    }

    public function setActive(int $id, bool $active): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET is_active = :is_active WHERE id = :id');
        $stmt->execute(['is_active' => $active ? 1 : 0, 'id' => $id]);
    }

    public function touchLogin(int $id): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET last_login_at = CURRENT_TIMESTAMP WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }
}
