<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Boq;
use App\Models\Finance;
use App\Models\FloorPlan;
use App\Models\Material;
use App\Models\ProjectDocument;
use App\Models\ProjectStructure;
use PDO;

/**
 * Single source of report data for PDF, Excel and the reports page.
 * Everything comes from the database; money totals use stored converted
 * snapshots in the project base currency only.
 */
final class ReportDataService
{
    public const DISCLAIMER = 'كل الكميات والتكاليف في هذا التقرير تقديرية للمساعدة في التخطيط فقط، وليست تصاميم تنفيذية للأساسات أو الأعمدة أو الكمرات أو التسليح، ولا توصيات إنشائية معتمدة. اعتماد التصميم الإنشائي النهائي يتطلب مراجعة مهندس مدني مختص.';

    public function __construct(private PDO $pdo)
    {
    }

    /** @param array<string,mixed> $project @return array<string,mixed> */
    public function projectReport(array $project): array
    {
        $projectId = (int) $project['id'];
        $finance = new Finance($this->pdo);
        $financeService = new FinanceService($this->pdo, $finance, new CurrencyService($this->pdo));
        $summary = $financeService->summary($project);
        $boq = new Boq($this->pdo);
        $items = $boq->items($projectId);
        $cost = CostCalculator::summarize(
            $items,
            (string) $project['base_currency'],
            $summary['planned'] > 0 ? $summary['planned'] : null
        );
        $run = $boq->latestRun($projectId);
        $results = null;
        $assumptions = null;
        if ($run !== null) {
            $decoded = json_decode((string) $run['results'], true);
            $results = is_array($decoded) ? $decoded : null;
            $decodedA = json_decode((string) $run['assumptions'], true);
            $assumptions = is_array($decodedA) ? $decodedA : null;
        }

        return [
            'generated_at' => date('Y-m-d H:i'),
            'project' => $project,
            'structure' => (new ProjectStructure($this->pdo))->tree($projectId),
            'plans' => $this->planSummaries($projectId),
            'boq_items' => $items,
            'cost' => $cost,
            'finance' => $summary,
            'budgets' => $finance->budgets($projectId),
            'expenses' => $finance->expenses($projectId),
            'purchases' => $finance->purchases($projectId),
            'stages' => $finance->stages($projectId),
            'latest_run' => $run,
            'results' => $results,
            'assumptions' => $assumptions,
            'documents_count' => (new ProjectDocument($this->pdo))->countForProject($projectId),
            'disclaimer' => self::DISCLAIMER,
        ];
    }

    /** @return array<int,array<string,mixed>> plan summaries decoded from stored JSON */
    public function planSummaries(int $projectId): array
    {
        $plans = (new FloorPlan($this->pdo))->listForProject($projectId);
        $out = [];
        foreach ($plans as $plan) {
            $data = json_decode((string) $plan['plan_data'], true);
            $floors = is_array($data['floors'] ?? null) ? $data['floors'] : [];
            $walls = 0;
            $rooms = 0;
            $openings = 0;
            $roomsArea = 0.0;
            foreach ($floors as $floor) {
                foreach (($floor['walls'] ?? []) as $wall) {
                    $walls++;
                    $openings += count($wall['openings'] ?? []);
                }
                foreach (($floor['rooms'] ?? []) as $room) {
                    $rooms++;
                    $roomsArea += (float) ($room['width'] ?? 0) * (float) ($room['depth'] ?? 0);
                }
            }
            $out[] = [
                'id' => (int) $plan['id'],
                'name' => (string) $plan['name'],
                'floor_name' => $plan['floor_name'] ?? null,
                'building_name' => $plan['building_name'] ?? null,
                'current_version' => (int) $plan['current_version'],
                'updated_at' => (string) $plan['updated_at'],
                'floors_count' => count($floors),
                'walls_count' => $walls,
                'rooms_count' => $rooms,
                'openings_count' => $openings,
                'rooms_area' => round($roomsArea, 2),
            ];
        }
        return $out;
    }

    /** Materials with latest price + full price history for Excel export. */
    public function materialsExport(): array
    {
        $model = new Material($this->pdo);
        $materials = $model->listMaterials();
        $history = [];
        foreach ($materials as $material) {
            foreach ($model->priceHistory((int) $material['id']) as $price) {
                $price['material_name'] = $material['name'];
                $price['unit'] = $material['unit'];
                $history[] = $price;
            }
        }
        return ['materials' => $materials, 'history' => $history, 'suppliers' => $model->suppliers()];
    }
}
