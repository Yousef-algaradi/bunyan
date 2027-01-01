<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class FloorPlan
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<int,array<string,mixed>> */
    public function listForProject(int $projectId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, f.name AS floor_name, b.name AS building_name, u.name AS creator_name
             FROM floor_plans p
             LEFT JOIN floors f ON f.id = p.floor_id
             LEFT JOIN buildings b ON b.id = f.building_id
             LEFT JOIN users u ON u.id = p.created_by
             WHERE p.project_id = :project_id ORDER BY p.updated_at DESC, p.id DESC'
        );
        $stmt->execute(['project_id' => $projectId]);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, f.name AS floor_name, b.name AS building_name
             FROM floor_plans p
             LEFT JOIN floors f ON f.id = p.floor_id
             LEFT JOIN buildings b ON b.id = f.building_id
             WHERE p.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function create(int $projectId, ?int $floorId, string $name, string $planJson, int $userId): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO floor_plans (project_id, floor_id, name, schema_version, current_version, plan_data, created_by)
             VALUES (:project_id, :floor_id, :name, 1, 1, :plan_data, :created_by)'
        );
        $stmt->execute([
            'project_id' => $projectId, 'floor_id' => $floorId, 'name' => trim($name),
            'plan_data' => $planJson, 'created_by' => $userId,
        ]);
        $id = (int) $this->pdo->lastInsertId();
        $this->insertVersion($id, 1, $planJson, 'إنشاء المخطط', $userId);
        return $id;
    }

    /** Saves a new version and makes it current, atomically. Returns the new version number. */
    public function saveVersion(int $planId, string $planJson, int $userId, ?string $note = null): int
    {
        $own = !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare('SELECT current_version FROM floor_plans WHERE id = :id');
            $stmt->execute(['id' => $planId]);
            $next = (int) $stmt->fetchColumn() + 1;
            $this->insertVersion($planId, $next, $planJson, $note, $userId);
            $update = $this->pdo->prepare(
                'UPDATE floor_plans SET plan_data = :plan_data, current_version = :version, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
            );
            $update->execute(['plan_data' => $planJson, 'version' => $next, 'id' => $planId]);
            if ($own) {
                $this->pdo->commit();
            }
            return $next;
        } catch (\Throwable $e) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function insertVersion(int $planId, int $version, string $planJson, ?string $note, int $userId): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO floor_plan_versions (plan_id, version_number, plan_data, note, created_by)
             VALUES (:plan_id, :version_number, :plan_data, :note, :created_by)'
        );
        $stmt->execute([
            'plan_id' => $planId, 'version_number' => $version, 'plan_data' => $planJson,
            'note' => $note, 'created_by' => $userId,
        ]);
    }

    /** @return array<int,array<string,mixed>> */
    public function versions(int $planId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT v.id, v.version_number, v.note, v.created_at, u.name AS creator_name
             FROM floor_plan_versions v LEFT JOIN users u ON u.id = v.created_by
             WHERE v.plan_id = :plan_id ORDER BY v.version_number DESC'
        );
        $stmt->execute(['plan_id' => $planId]);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function version(int $planId, int $versionNumber): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM floor_plan_versions WHERE plan_id = :plan_id AND version_number = :version_number LIMIT 1'
        );
        $stmt->execute(['plan_id' => $planId, 'version_number' => $versionNumber]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return array<int,array<string,mixed>> floors of a project with building names */
    public function floorsForProject(int $projectId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT f.*, b.name AS building_name FROM floors f
             JOIN buildings b ON b.id = f.building_id
             WHERE b.project_id = :project_id ORDER BY b.id, f.floor_number, f.id'
        );
        $stmt->execute(['project_id' => $projectId]);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null floor row only if it belongs to the project */
    public function floorInProject(int $projectId, int $floorId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT f.* FROM floors f JOIN buildings b ON b.id = f.building_id
             WHERE f.id = :floor_id AND b.project_id = :project_id LIMIT 1'
        );
        $stmt->execute(['floor_id' => $floorId, 'project_id' => $projectId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function countForProject(int $projectId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM floor_plans WHERE project_id = :id');
        $stmt->execute(['id' => $projectId]);
        return (int) $stmt->fetchColumn();
    }
}
