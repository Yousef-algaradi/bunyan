<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Finance;
use App\Models\Project;
use PDO;

final class DashboardService
{
    public function __construct(private PDO $pdo, private Project $projects, private Finance $finance, private FinanceService $financeService)
    {
    }

    /**
     * Real indicators for projects the user can access.
     * Money is grouped by each project's base currency; converted snapshots only.
     *
     * @return array<string,mixed>
     */
    public function stats(array $user): array
    {
        $projects = $this->projects->listAccessible($user);
        $active = 0;
        $byCurrency = [];
        $stageCosts = [];
        $progressSum = 0.0;
        $progressProjects = 0;
        foreach ($projects as $project) {
            if (!in_array($project['status'], ['archived', 'completed'], true)) {
                $active++;
            }
            $summary = $this->financeService->summary($project);
            $currency = (string) $project['base_currency'];
            $byCurrency[$currency]['planned'] = ($byCurrency[$currency]['planned'] ?? 0) + $summary['planned'];
            $byCurrency[$currency]['actual'] = ($byCurrency[$currency]['actual'] ?? 0) + $summary['actual'];
            $byCurrency[$currency]['remaining'] = ($byCurrency[$currency]['remaining'] ?? 0) + $summary['remaining'];
            foreach ($summary['stage_costs'] as $stage) {
                $key = $currency . '|' . $stage['name'];
                $stageCosts[$key] = [
                    'currency' => $currency,
                    'stage' => (string) $stage['name'],
                    'actual' => ($stageCosts[$key]['actual'] ?? 0) + (float) $stage['actual_amount'],
                    'budget' => ($stageCosts[$key]['budget'] ?? 0) + (float) ($stage['converted_budget_amount'] ?? 0),
                ];
            }
            if ($summary['stage_costs'] !== []) {
                $progressSum += $summary['progress'];
                $progressProjects++;
            }
        }
        $stageCosts = array_values(array_filter($stageCosts, static fn (array $s): bool => $s['actual'] > 0 || $s['budget'] > 0));
        usort($stageCosts, static fn (array $a, array $b): int => $b['actual'] <=> $a['actual']);
        return [
            'project_count' => count($projects),
            'active_count' => $active,
            'by_currency' => $byCurrency,
            'stage_costs' => array_slice($stageCosts, 0, 8),
            'average_progress' => $progressProjects > 0 ? round($progressSum / $progressProjects, 2) : 0.0,
            'recent_projects' => array_slice($projects, 0, 5),
        ];
    }
}
