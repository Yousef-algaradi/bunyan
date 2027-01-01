<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Finance
{
    public const STAGE_STATUSES = [
        'not_started' => 'لم تبدأ', 'in_progress' => 'قيد التنفيذ',
        'completed' => 'مكتملة', 'on_hold' => 'متوقفة مؤقتاً',
    ];

    public const DEFAULT_STAGES = [
        'تجهيز الموقع', 'الحفر', 'الأساسات', 'الهيكل الإنشائي',
        'الجدران', 'السقف', 'الكهرباء والسباكة', 'التشطيبات',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    public function createDefaultStages(int $projectId, string $currency): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO project_stages (project_id, name, sort_order, status, budget_amount, currency, converted_budget_amount, progress_percent)
             VALUES (:p, :n, :o, \'not_started\', 0, :c, 0, 0)'
        );
        foreach (self::DEFAULT_STAGES as $i => $name) {
            $stmt->execute(['p' => $projectId, 'n' => $name, 'o' => $i + 1, 'c' => $currency]);
        }
    }

    /** Stages with actual cost derived from linked expenses (converted amounts). */
    public function stages(int $projectId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.*, COALESCE(SUM(e.converted_amount), 0) AS actual_amount, COUNT(e.id) AS expenses_count
             FROM project_stages s LEFT JOIN expenses e ON e.stage_id = s.id
             WHERE s.project_id = :id GROUP BY s.id ORDER BY s.sort_order, s.id'
        );
        $stmt->execute(['id' => $projectId]);
        return $stmt->fetchAll() ?: [];
    }

    public function createStage(array $d): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO project_stages (project_id, name, sort_order, status, budget_amount, currency, exchange_rate_id, exchange_rate_snapshot, converted_budget_amount, progress_percent, start_date, end_date)
             VALUES (:project_id, :name, :sort_order, :status, :budget_amount, :currency, :exchange_rate_id, :exchange_rate_snapshot, :converted_budget_amount, :progress_percent, :start_date, :end_date)'
        );
        $stmt->execute($d);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateStage(int $id, array $d): void
    {
        $d['id'] = $id;
        $this->pdo->prepare(
            'UPDATE project_stages SET name = :name, sort_order = :sort_order, status = :status, budget_amount = :budget_amount, currency = :currency,
             exchange_rate_id = :exchange_rate_id, exchange_rate_snapshot = :exchange_rate_snapshot, converted_budget_amount = :converted_budget_amount,
             progress_percent = :progress_percent, start_date = :start_date, end_date = :end_date WHERE id = :id'
        )->execute($d);
    }

    public function deleteStage(int $id): void
    {
        $this->pdo->prepare('DELETE FROM project_stages WHERE id = :id')->execute(['id' => $id]);
    }

    public function stageProjectId(int $stageId): ?int
    {
        $stmt = $this->pdo->prepare('SELECT project_id FROM project_stages WHERE id = :id');
        $stmt->execute(['id' => $stageId]);
        $v = $stmt->fetchColumn();
        return $v === false ? null : (int) $v;
    }

    public function budgets(int $projectId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM budgets WHERE project_id = :id ORDER BY id DESC');
        $stmt->execute(['id' => $projectId]);
        return $stmt->fetchAll() ?: [];
    }

    public function createBudget(array $d): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO budgets (project_id, name, amount, currency, exchange_rate_id, exchange_rate_snapshot, converted_amount, base_currency, notes, created_by)
             VALUES (:project_id, :name, :amount, :currency, :exchange_rate_id, :exchange_rate_snapshot, :converted_amount, :base_currency, :notes, :created_by)'
        );
        $stmt->execute($d);
        return (int) $this->pdo->lastInsertId();
    }

    public function deleteBudget(int $id): void
    {
        $this->pdo->prepare('DELETE FROM budgets WHERE id = :id')->execute(['id' => $id]);
    }

    public function budgetProjectId(int $budgetId): ?int
    {
        $stmt = $this->pdo->prepare('SELECT project_id FROM budgets WHERE id = :id');
        $stmt->execute(['id' => $budgetId]);
        $v = $stmt->fetchColumn();
        return $v === false ? null : (int) $v;
    }

    public function expenses(int $projectId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT e.*, s.name AS stage_name, b.name AS budget_name FROM expenses e
             LEFT JOIN project_stages s ON s.id = e.stage_id LEFT JOIN budgets b ON b.id = e.budget_id
             WHERE e.project_id = :id ORDER BY e.expense_date DESC, e.id DESC'
        );
        $stmt->execute(['id' => $projectId]);
        return $stmt->fetchAll() ?: [];
    }

    public function createExpense(array $d): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO expenses (project_id, stage_id, budget_id, purchase_id, title, category, amount, currency, expense_date, exchange_rate_id, exchange_rate_snapshot, converted_amount, base_currency, notes, created_by)
             VALUES (:project_id, :stage_id, :budget_id, :purchase_id, :title, :category, :amount, :currency, :expense_date, :exchange_rate_id, :exchange_rate_snapshot, :converted_amount, :base_currency, :notes, :created_by)'
        );
        $stmt->execute($d);
        return (int) $this->pdo->lastInsertId();
    }

    public function deleteExpense(int $id): void
    {
        $this->pdo->prepare('DELETE FROM expenses WHERE id = :id')->execute(['id' => $id]);
    }

    public function expenseProjectId(int $expenseId): ?int
    {
        $stmt = $this->pdo->prepare('SELECT project_id FROM expenses WHERE id = :id');
        $stmt->execute(['id' => $expenseId]);
        $v = $stmt->fetchColumn();
        return $v === false ? null : (int) $v;
    }

    public function purchases(int $projectId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT pu.*, s.name AS stage_name, sup.name AS supplier_name, m.name AS material_name FROM purchases pu
             LEFT JOIN project_stages s ON s.id = pu.stage_id
             LEFT JOIN suppliers sup ON sup.id = pu.supplier_id
             LEFT JOIN materials m ON m.id = pu.material_id
             WHERE pu.project_id = :id ORDER BY pu.purchase_date DESC, pu.id DESC'
        );
        $stmt->execute(['id' => $projectId]);
        return $stmt->fetchAll() ?: [];
    }

    public function createPurchase(array $d): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO purchases (project_id, stage_id, supplier_id, material_id, title, quantity, unit_price, total_amount, currency, purchase_date, exchange_rate_id, exchange_rate_snapshot, converted_amount, base_currency, notes, created_by)
             VALUES (:project_id, :stage_id, :supplier_id, :material_id, :title, :quantity, :unit_price, :total_amount, :currency, :purchase_date, :exchange_rate_id, :exchange_rate_snapshot, :converted_amount, :base_currency, :notes, :created_by)'
        );
        $stmt->execute($d);
        return (int) $this->pdo->lastInsertId();
    }

    public function deletePurchase(int $id): void
    {
        // Linked expense is removed by ON DELETE CASCADE.
        $this->pdo->prepare('DELETE FROM purchases WHERE id = :id')->execute(['id' => $id]);
    }

    public function purchaseProjectId(int $purchaseId): ?int
    {
        $stmt = $this->pdo->prepare('SELECT project_id FROM purchases WHERE id = :id');
        $stmt->execute(['id' => $purchaseId]);
        $v = $stmt->fetchColumn();
        return $v === false ? null : (int) $v;
    }
}
