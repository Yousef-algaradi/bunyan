<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Project
{
    public const STATUSES = [
        'draft' => 'مسودة', 'design' => 'قيد التصميم', 'approved' => 'معتمد',
        'building' => 'قيد البناء', 'completed' => 'مكتمل', 'archived' => 'مؤرشف',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    public function countForUser(int $userId, bool $isAdmin): int
    {
        if ($isAdmin) {
            return (int) $this->pdo->query('SELECT COUNT(*) FROM projects')->fetchColumn();
        }
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM projects WHERE user_id = :user_id OR assigned_engineer_id = :user_id');
        $stmt->execute(['user_id' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    private function selectSql(): string
    {
        return 'SELECT p.*, owner.name AS owner_name, eng.name AS engineer_name
                FROM projects p
                JOIN users owner ON owner.id = p.user_id
                LEFT JOIN users eng ON eng.id = p.assigned_engineer_id';
    }

    /** @return array<int,array<string,mixed>> */
    public function listAccessible(array $user, string $search = '', string $status = ''): array
    {
        $sql = $this->selectSql() . ' WHERE 1=1';
        $params = [];
        if (!self::isAdmin($user)) {
            $sql .= ' AND (p.user_id = :uid OR p.assigned_engineer_id = :uid)';
            $params['uid'] = (int) $user['id'];
        }
        if (trim($search) !== '') {
            $sql .= ' AND (p.name LIKE :search ESCAPE CHAR(92) OR p.location LIKE :search ESCAPE CHAR(92) OR p.description LIKE :search ESCAPE CHAR(92))';
            $params['search'] = '%' . like_escape(trim($search)) . '%';
        }
        if ($status !== '' && isset(self::STATUSES[$status])) {
            $sql .= ' AND p.status = :status';
            $params['status'] = $status;
        }
        $sql .= ' ORDER BY p.updated_at DESC, p.id DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare($this->selectSql() . ' WHERE p.id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public static function isAdmin(array $user): bool
    {
        return in_array('administrator', $user['roles'] ?? [], true)
            || User::normalizeRole((string) ($user['role_slug'] ?? $user['role'] ?? '')) === 'administrator';
    }

    public static function canAccess(array $user, array $project): bool
    {
        return self::isAdmin($user)
            || (int) $project['user_id'] === (int) $user['id']
            || (int) ($project['assigned_engineer_id'] ?? 0) === (int) $user['id'];
    }

    public static function canManage(array $user, array $project): bool
    {
        // Owner and administrator manage the project record itself.
        // An assigned engineer can work on structure/finance but not delete/archive/reassign.
        return self::isAdmin($user) || (int) $project['user_id'] === (int) $user['id'];
    }

    /** @param array<string,mixed> $data */
    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO projects (user_id, assigned_engineer_id, name, description, location, land_area, land_length, land_width, floors_count, building_area, start_date, expected_end_date, status, budget_amount, base_currency)
             VALUES (:user_id, :assigned_engineer_id, :name, :description, :location, :land_area, :land_length, :land_width, :floors_count, :building_area, :start_date, :expected_end_date, :status, :budget_amount, :base_currency)'
        );
        $stmt->execute($data);
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function update(int $id, array $data): void
    {
        $data['id'] = $id;
        $stmt = $this->pdo->prepare(
            'UPDATE projects SET assigned_engineer_id = :assigned_engineer_id, name = :name, description = :description, location = :location,
             land_area = :land_area, land_length = :land_length, land_width = :land_width, floors_count = :floors_count,
             building_area = :building_area, start_date = :start_date, expected_end_date = :expected_end_date,
             status = :status, budget_amount = :budget_amount, base_currency = :base_currency WHERE id = :id'
        );
        $stmt->execute($data);
    }

    public function archive(int $id): void
    {
        $stmt = $this->pdo->prepare("UPDATE projects SET status = 'archived', archived_at = CURRENT_TIMESTAMP WHERE id = :id");
        $stmt->execute(['id' => $id]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM projects WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    /** Counts of records that make hard deletion unsafe. @return array<string,int> */
    public function relatedCounts(int $id): array
    {
        $counts = [];
        foreach (['buildings', 'budgets', 'expenses', 'purchases'] as $table) {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE project_id = :id");
            $stmt->execute(['id' => $id]);
            $counts[$table] = (int) $stmt->fetchColumn();
        }
        return $counts;
    }

    public function hasFinanceRecords(int $id): bool
    {
        foreach (['budgets', 'expenses', 'purchases'] as $table) {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE project_id = :id");
            $stmt->execute(['id' => $id]);
            if ((int) $stmt->fetchColumn() > 0) {
                return true;
            }
        }
        return false;
    }

    /** @return array<int,array<string,mixed>> active engineers for assignment */
    public function engineers(): array
    {
        $stmt = $this->pdo->query(
            "SELECT DISTINCT u.id, u.name, u.email FROM users u
             LEFT JOIN user_roles ur ON ur.user_id = u.id
             LEFT JOIN roles r ON r.id = ur.role_id
             WHERE u.is_active = 1 AND (r.slug = 'engineer' OR (r.slug IS NULL AND u.role = 'engineer'))
             ORDER BY u.name"
        );
        return $stmt->fetchAll() ?: [];
    }
}
