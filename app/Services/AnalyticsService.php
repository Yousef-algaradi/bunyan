<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Finance;
use App\Models\Project;
use PDO;

/**
 * Chart data from real records only. Money is always grouped by currency
 * (each project's base currency, using stored converted snapshots);
 * different currencies are never summed together.
 */
final class AnalyticsService
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param array<int,array<string,mixed>> $projects accessible projects (already permission-filtered)
     * @return array<string,mixed>
     */
    public function charts(array $projects): array
    {
        $finance = new Finance($this->pdo);
        $financeService = new FinanceService($this->pdo, $finance, new CurrencyService($this->pdo));

        $budgetVsActual = [];   // currency => [planned, actual]
        $stageCosts = [];       // "currency|stage" => actual
        $monthly = [];          // currency => month => actual
        $progress = [];         // project name => percent
        $byStatus = [];         // status label => count
        $projectIds = [];

        foreach ($projects as $project) {
            $projectIds[] = (int) $project['id'];
            $currency = (string) $project['base_currency'];
            $summary = $financeService->summary($project);
            $budgetVsActual[$currency]['planned'] = ($budgetVsActual[$currency]['planned'] ?? 0) + $summary['planned'];
            $budgetVsActual[$currency]['actual'] = ($budgetVsActual[$currency]['actual'] ?? 0) + $summary['actual'];
            foreach ($summary['stage_costs'] as $stage) {
                $actual = (float) $stage['actual_amount'];
                if ($actual > 0) {
                    $key = $currency . '|' . $stage['name'];
                    $stageCosts[$key] = ($stageCosts[$key] ?? 0) + $actual;
                }
            }
            foreach ($finance->expenses((int) $project['id']) as $expense) {
                $month = substr((string) $expense['expense_date'], 0, 7);
                if (preg_match('/^\d{4}-\d{2}$/', $month) === 1) {
                    $monthly[$currency][$month] = ($monthly[$currency][$month] ?? 0) + (float) $expense['converted_amount'];
                }
            }
            if ($summary['stage_costs'] !== []) {
                $progress[(string) $project['name']] = $summary['progress'];
            }
            $label = Project::STATUSES[(string) $project['status']] ?? (string) $project['status'];
            $byStatus[$label] = ($byStatus[$label] ?? 0) + 1;
        }

        // Top material costs from purchases (converted snapshots), per currency.
        $topMaterials = [];
        if ($projectIds !== []) {
            $placeholders = implode(',', array_fill(0, count($projectIds), '?'));
            $stmt = $this->pdo->prepare(
                "SELECT pu.base_currency AS currency,
                        COALESCE(m.name, pu.title) AS material_name,
                        SUM(pu.converted_amount) AS total
                 FROM purchases pu LEFT JOIN materials m ON m.id = pu.material_id
                 WHERE pu.project_id IN ({$placeholders})
                 GROUP BY pu.base_currency, material_name
                 ORDER BY total DESC LIMIT 8"
            );
            $stmt->execute($projectIds);
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $topMaterials[] = [
                    'label' => (string) $row['material_name'] . ' (' . $row['currency'] . ')',
                    'currency' => (string) $row['currency'],
                    'total' => round((float) $row['total'], 2),
                ];
            }
        }

        ksort($budgetVsActual);
        foreach ($monthly as &$months) {
            ksort($months);
        }
        unset($months);
        arsort($stageCosts);

        return [
            'has_projects' => $projects !== [],
            'budget_vs_actual' => $budgetVsActual,
            'stage_costs' => array_slice($stageCosts, 0, 10, true),
            'monthly_spending' => $monthly,
            'top_materials' => $topMaterials,
            'progress' => $progress,
            'by_status' => $byStatus,
            'has_money_data' => array_filter(
                $budgetVsActual,
                static fn (array $v): bool => ($v['planned'] ?? 0) > 0 || ($v['actual'] ?? 0) > 0
            ) !== [],
        ];
    }
}
