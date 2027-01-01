<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Boq;
use App\Models\Finance;
use App\Models\FloorPlan;
use App\Models\Material;
use App\Models\Project;
use App\Services\BoqService;
use App\Services\CostCalculator;
use App\Services\CurrencyService;
use App\Services\FinanceService;
use App\Services\PlanCalculationService;
use App\Services\PlanValidator;
use InvalidArgumentException;

/** Phase 4: engineering calculations, BOQ and cost summary per project/plan. */
final class CalculationsController extends Controller
{
    private Project $projects;
    private FloorPlan $plans;
    private Boq $boq;
    private BoqService $boqService;
    private PlanCalculationService $calculator;

    /** @param array<string,mixed> $config */
    public function __construct(array $config, string $basePath)
    {
        parent::__construct($config, $basePath);
        $this->projects = new Project($this->pdo);
        $this->plans = new FloorPlan($this->pdo);
        $this->boq = new Boq($this->pdo);
        $this->boqService = new BoqService($this->pdo, $this->boq, new CurrencyService($this->pdo));
        $this->calculator = new PlanCalculationService();
    }

    public function index(): void
    {
        $user = $this->user('calculations.view');
        $accessible = $this->projects->listAccessible($user);
        $projectId = (int) ($_GET['project_id'] ?? ($accessible[0]['id'] ?? 0));
        $project = null;
        foreach ($accessible as $candidate) {
            if ((int) $candidate['id'] === $projectId) {
                $project = $candidate;
                break;
            }
        }
        if ((int) ($_GET['project_id'] ?? 0) > 0 && $project === null) {
            $this->forbidden($user);
        }

        $plans = $project !== null ? $this->plans->listForProject((int) $project['id']) : [];
        $plan = null;
        $planId = (int) ($_GET['plan_id'] ?? 0);
        foreach ($plans as $candidate) {
            if ((int) $candidate['id'] === $planId) {
                $plan = $this->plans->find($planId);
                break;
            }
        }
        if ($plan === null && $plans !== []) {
            $plan = $this->plans->find((int) $plans[0]['id']);
        }

        $run = null;
        $results = null;
        $assumptions = PlanCalculationService::normalizeAssumptions([]);
        if ($project !== null) {
            $run = $this->boq->latestRun((int) $project['id'], $plan !== null ? (int) $plan['id'] : null);
            if ($run !== null) {
                $results = json_decode((string) $run['results'], true);
                $assumptions = PlanCalculationService::normalizeAssumptions(
                    json_decode((string) $run['assumptions'], true) ?: []
                );
            }
        }

        $items = $project !== null ? $this->boq->items((int) $project['id']) : [];
        $financeSummary = null;
        $costSummary = null;
        if ($project !== null) {
            $finance = new Finance($this->pdo);
            $financeSummary = (new FinanceService($this->pdo, $finance, new CurrencyService($this->pdo)))->summary($project);
            $costSummary = CostCalculator::summarize(
                $items,
                (string) $project['base_currency'],
                $financeSummary['planned'] > 0 ? $financeSummary['planned'] : null
            );
        }

        $this->render('calculations/index', 'الحسابات وBOQ | بُنيان', '/calculations', $user, [
            'accessibleProjects' => $accessible,
            'project' => $project,
            'plans' => $plans,
            'plan' => $plan,
            'run' => $run,
            'results' => is_array($results) ? $results : null,
            'assumptions' => $assumptions,
            'items' => $items,
            'costSummary' => $costSummary,
            'financeSummary' => $financeSummary,
            'stages' => $project !== null ? (new Finance($this->pdo))->stages((int) $project['id']) : [],
            'materialsList' => (new Material($this->pdo))->listMaterials(),
            'canManage' => in_array('calculations.manage', $user['permissions'] ?? [], true),
        ]);
    }

    /** Runs calculations from the saved plan JSON and optionally generates BOQ. */
    public function run(): void
    {
        $user = $this->user('calculations.manage');
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $planId = (int) ($_POST['plan_id'] ?? 0);
        $back = '/calculations?project_id=' . $projectId . ($planId > 0 ? '&plan_id=' . $planId : '');
        $this->guardCsrf($back);
        try {
            $project = $this->accessibleProject($user, $projectId);
            $plan = $planId > 0 ? $this->plans->find($planId) : null;
            if ($plan === null || (int) $plan['project_id'] !== (int) $project['id']) {
                throw new InvalidArgumentException('اختر مخططاً محفوظاً من مخططات هذا المشروع أولاً؛ الحسابات تُشتق من JSON المخطط نفسه.');
            }
            $document = (new PlanValidator())->validate(json_decode((string) $plan['plan_data'], true) ?: []);
            $assumptions = PlanCalculationService::normalizeAssumptions([
                'block' => is_array($_POST['block'] ?? null) ? $_POST['block'] : [],
                'concrete' => [
                    'elements' => is_array($_POST['concrete_elements'] ?? null) ? $_POST['concrete_elements'] : [],
                    'waste_percent' => $_POST['concrete_waste_percent'] ?? null,
                    'material_id' => $_POST['concrete_material_id'] ?? null,
                    'stage_id' => $_POST['concrete_stage_id'] ?? null,
                ],
                'materials' => is_array($_POST['material_rows'] ?? null) ? $_POST['material_rows'] : [],
            ]);
            $results = $this->calculator->calculate($document, $assumptions);
            $runId = $this->boq->createRun(
                (int) $project['id'], (int) $plan['id'], (int) $plan['current_version'],
                $assumptions, $results, (int) $user['id']
            );
            $this->activity->record((int) $user['id'], 'calculation.run', 'calculation_run', $runId, [
                'project_id' => (int) $project['id'], 'plan_id' => (int) $plan['id'],
                'plan_version' => (int) $plan['current_version'],
                'incomplete' => $results['incomplete'],
            ]);
            $message = 'تم حساب الكميات من إصدار المخطط ' . (int) $plan['current_version'] . ' وحفظ الافتراضات والنتائج.';
            if (!empty($_POST['generate_boq'])) {
                $generated = $this->boqService->generate($project, $plan, $runId, $results, (int) $user['id']);
                $this->activity->record((int) $user['id'], 'boq.generated', 'boq', $runId, [
                    'project_id' => (int) $project['id'], 'created' => $generated['created'],
                ]);
                $message .= ' وُلّد ' . $generated['created'] . ' بند BOQ.';
                if ($generated['warnings'] !== []) {
                    $message .= ' تنبيهات: ' . implode(' ', $generated['warnings']);
                }
            }
            if ($results['incomplete'] !== []) {
                $message .= ' نتائج غير مكتملة: ' . implode(' ', $results['incomplete']);
            }
            $this->ok($back, $message);
        } catch (\Throwable $e) {
            $this->fail($back, $e);
        }
    }

    /** Manual BOQ create/update/delete with documented edits. */
    public function boqStore(): void
    {
        $user = $this->user('calculations.manage');
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $planId = (int) ($_POST['plan_id'] ?? 0);
        $back = '/calculations?project_id=' . $projectId . ($planId > 0 ? '&plan_id=' . $planId : '');
        $this->guardCsrf($back);
        try {
            $project = $this->accessibleProject($user, $projectId);
            $action = (string) ($_POST['action'] ?? 'create');
            if ($action === 'delete') {
                $item = $this->boq->findItem((int) ($_POST['id'] ?? 0));
                if ($item === null || (int) $item['project_id'] !== (int) $project['id']) {
                    throw new InvalidArgumentException('بند BOQ غير موجود في هذا المشروع.');
                }
                $this->boq->deleteItem((int) $item['id']);
                $this->activity->record((int) $user['id'], 'boq.deleted', 'boq_item', (int) $item['id'], ['name' => $item['name']]);
                $this->ok($back, 'حُذف بند BOQ «' . $item['name'] . '».');
            }
            $existing = null;
            if ($action === 'update') {
                $existing = $this->boq->findItem((int) ($_POST['id'] ?? 0));
                if ($existing === null || (int) $existing['project_id'] !== (int) $project['id']) {
                    throw new InvalidArgumentException('بند BOQ غير موجود في هذا المشروع.');
                }
            }
            $id = $this->boqService->saveManual($project, $_POST, (int) $user['id'], $existing);
            $this->activity->record((int) $user['id'], $existing !== null ? 'boq.updated' : 'boq.created', 'boq_item', $id, [
                'project_id' => (int) $project['id'],
                'source' => $existing['source'] ?? 'manual',
                'manual_edit' => $existing !== null,
            ]);
            $this->ok($back, $existing !== null
                ? 'حُفظ تعديل بند BOQ ووُثّق في سجل النشاط؛ لن تستبدله إعادة التوليد.'
                : 'أُضيف بند BOQ اليدوي الموثق.');
        } catch (\Throwable $e) {
            $this->fail($back, $e);
        }
    }

    /** @param array<string,mixed> $user @return array<string,mixed> */
    private function accessibleProject(array $user, int $id): array
    {
        $project = $id > 0 ? $this->projects->find($id) : null;
        if ($project === null) {
            $this->notFound($user);
        }
        if (!Project::canAccess($user, $project)) {
            $this->forbidden($user);
        }
        return $project;
    }
}
