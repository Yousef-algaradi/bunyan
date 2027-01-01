<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/** Calculation runs and BOQ items (phase 4). */
final class Boq
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @param array<string,mixed> $assumptions @param array<string,mixed> $results */
    public function createRun(int $projectId, ?int $planId, ?int $planVersion, array $assumptions, array $results, int $userId): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO calculation_runs (project_id, plan_id, plan_version, assumptions, results, created_by)
             VALUES (:project_id, :plan_id, :plan_version, :assumptions, :results, :created_by)'
        );
        $stmt->execute([
            'project_id' => $projectId, 'plan_id' => $planId, 'plan_version' => $planVersion,
            'assumptions' => json_encode($assumptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'results' => json_encode($results, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_by' => $userId,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string,mixed>|null latest run for a project (optionally for one plan) */
    public function latestRun(int $projectId, ?int $planId = null): ?array
    {
        $sql = 'SELECT * FROM calculation_runs WHERE project_id = :project_id';
        $params = ['project_id' => $projectId];
        if ($planId !== null) {
            $sql .= ' AND plan_id = :plan_id';
            $params['plan_id'] = $planId;
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY id DESC LIMIT 1');
        $stmt->execute($params);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return array<int,array<string,mixed>> items with stage/material names */
    public function items(int $projectId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT b.*, s.name AS stage_name, m.name AS material_name, p.name AS plan_name
             FROM boq_items b
             LEFT JOIN project_stages s ON s.id = b.stage_id
             LEFT JOIN materials m ON m.id = b.material_id
             LEFT JOIN floor_plans p ON p.id = b.plan_id
             WHERE b.project_id = :project_id ORDER BY b.sort_order, b.id'
        );
        $stmt->execute(['project_id' => $projectId]);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function findItem(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM boq_items WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @param array<string,mixed> $d */
    public function createItem(array $d): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO boq_items (project_id, plan_id, calculation_run_id, stage_id, material_id, category, name, description,
                unit, quantity, unit_price, currency, total_amount, exchange_rate_id, exchange_rate_snapshot, converted_amount,
                base_currency, calculation_method, assumptions, source, is_modified, sort_order, created_by)
             VALUES (:project_id, :plan_id, :calculation_run_id, :stage_id, :material_id, :category, :name, :description,
                :unit, :quantity, :unit_price, :currency, :total_amount, :exchange_rate_id, :exchange_rate_snapshot, :converted_amount,
                :base_currency, :calculation_method, :assumptions, :source, :is_modified, :sort_order, :created_by)'
        );
        $stmt->execute($d);
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $d */
    public function updateItem(int $id, array $d): void
    {
        $d['id'] = $id;
        $this->pdo->prepare(
            'UPDATE boq_items SET stage_id = :stage_id, material_id = :material_id, category = :category, name = :name,
                description = :description, unit = :unit, quantity = :quantity, unit_price = :unit_price, currency = :currency,
                total_amount = :total_amount, exchange_rate_id = :exchange_rate_id, exchange_rate_snapshot = :exchange_rate_snapshot,
                converted_amount = :converted_amount, base_currency = :base_currency, calculation_method = :calculation_method,
                assumptions = :assumptions, is_modified = :is_modified, updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        )->execute($d);
    }

    public function deleteItem(int $id): void
    {
        $this->pdo->prepare('DELETE FROM boq_items WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * Removes previously generated, unmodified items for a plan before
     * regeneration. Manual and manually-modified items are always preserved.
     */
    public function deleteGeneratedUnmodified(int $projectId, ?int $planId): int
    {
        $sql = "DELETE FROM boq_items WHERE project_id = :project_id AND source = 'generated' AND is_modified = 0";
        $params = ['project_id' => $projectId];
        if ($planId !== null) {
            $sql .= ' AND plan_id = :plan_id';
            $params['plan_id'] = $planId;
        } else {
            $sql .= ' AND plan_id IS NULL';
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }
}
