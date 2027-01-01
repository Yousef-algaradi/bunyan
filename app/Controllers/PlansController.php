<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Session;
use App\Models\FloorPlan;
use App\Models\Journey;
use App\Models\Project;
use App\Services\PlanService;

final class PlansController extends Controller
{
    private Project $projects;
    private FloorPlan $plans;
    private PlanService $service;

    /** @param array<string,mixed> $config */
    public function __construct(array $config, string $basePath)
    {
        parent::__construct($config, $basePath);
        $this->projects = new Project($this->pdo);
        $this->plans = new FloorPlan($this->pdo);
        $this->service = new PlanService($this->plans);
    }

    public function index(): void
    {
        $user = $this->user('plans.view');
        $project = $this->accessibleProject($user, (int) ($_GET['project_id'] ?? 0));
        $this->render('plans/index', 'المخططات 2D | بُنيان', '/plans', $user, [
            'project' => $project,
            'plans' => $this->plans->listForProject((int) $project['id']),
            'floors' => $this->plans->floorsForProject((int) $project['id']),
            'preselectedFloor' => (int) ($_GET['floor_id'] ?? 0),
            'canManage' => in_array('plans.manage', $user['permissions'] ?? [], true),
        ]);
    }

    public function store(): void
    {
        $user = $this->user('plans.manage');
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $this->guardCsrf('/plans?project_id=' . $projectId);
        $project = $this->accessibleProject($user, $projectId);
        try {
            $floorId = (int) ($_POST['floor_id'] ?? 0);
            $id = $this->service->create(
                (int) $project['id'],
                $floorId > 0 ? $floorId : null,
                (string) ($_POST['name'] ?? ''),
                (int) $user['id']
            );
            $this->activity->record((int) $user['id'], 'plan.created', 'floor_plan', $id, ['project_id' => (int) $project['id']]);
            $this->ok('/plans/editor?id=' . $id, 'تم إنشاء المخطط. ارسم الجدران والغرف ثم احفظ.');
        } catch (\Throwable $e) {
            $this->fail('/plans?project_id=' . $projectId, $e);
        }
    }

    public function editor(): void
    {
        $user = $this->user('plans.view');
        $plan = $this->accessiblePlan($user, (int) ($_GET['id'] ?? 0));
        $project = $this->accessibleProject($user, (int) $plan['project_id']);
        $this->render('plans/editor', 'محرر المخطط | بُنيان', '/plans', $user, [
            'project' => $project,
            'plan' => $plan,
            'canManage' => in_array('plans.manage', $user['permissions'] ?? [], true),
        ]);
    }

    /** AJAX save from the editor; answers JSON. */
    public function save(): void
    {
        $user = $this->user('plans.manage');
        header('Content-Type: application/json; charset=utf-8');
        if (!Session::validateCsrf($_POST['_csrf_token'] ?? null)) {
            http_response_code(419);
            echo json_encode(['ok' => false, 'message' => 'انتهت صلاحية الجلسة. حدّث الصفحة وحاول مرة أخرى.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $plan = $this->plans->find((int) ($_POST['plan_id'] ?? 0));
        $project = $plan !== null ? $this->projects->find((int) $plan['project_id']) : null;
        if ($plan === null || $project === null || !Project::canAccess($user, $project)) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'message' => 'المخطط غير موجود أو لا تملك صلاحية الوصول إليه.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        try {
            $version = $this->service->save((int) $plan['id'], (string) ($_POST['plan_data'] ?? ''), (int) $user['id']);
            $this->activity->record((int) $user['id'], 'plan.saved', 'floor_plan', (int) $plan['id'], ['version' => $version]);
            echo json_encode(['ok' => true, 'version' => $version, 'message' => 'تم حفظ المخطط كإصدار ' . $version . '.'], JSON_UNESCAPED_UNICODE);
        } catch (\InvalidArgumentException $e) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    /** Phase 4: 3D view built from the same saved plan JSON. */
    public function view3d(): void
    {
        $user = $this->user('calculations.view');
        $plan = $this->accessiblePlan($user, (int) ($_GET['id'] ?? 0));
        $project = $this->accessibleProject($user, (int) $plan['project_id']);
        $this->render('plans/view3d', 'العرض ثلاثي الأبعاد | بُنيان', '/calculations', $user, [
            'project' => $project,
            'plan' => $plan,
            'design' => (new Journey($this->pdo))->customization((int) $project['id']),
        ]);
    }

    /** Cinematic 3D walkthrough built from the same saved plan + design. */
    public function tour(): void
    {
        $user = $this->user('calculations.view');
        $plan = $this->accessiblePlan($user, (int) ($_GET['id'] ?? 0));
        $project = $this->accessibleProject($user, (int) $plan['project_id']);
        $this->render('plans/tour', 'شاهد منزلك الآن | بُنيان', '/journey', $user, [
            'project' => $project,
            'plan' => $plan,
            'design' => (new Journey($this->pdo))->customization((int) $project['id']),
        ]);
    }

    /** Latest saved plan JSON for rebuilding the 3D model after editor saves. */
    public function data(): void
    {
        $user = $this->user('calculations.view');
        header('Content-Type: application/json; charset=utf-8');
        $plan = $this->plans->find((int) ($_GET['id'] ?? 0));
        $project = $plan !== null ? $this->projects->find((int) $plan['project_id']) : null;
        if ($plan === null || $project === null || !Project::canAccess($user, $project)) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'message' => 'المخطط غير موجود أو لا تملك صلاحية الوصول إليه.'], JSON_UNESCAPED_UNICODE);
            return;
        }
        echo json_encode([
            'ok' => true,
            'version' => (int) $plan['current_version'],
            'plan' => json_decode((string) $plan['plan_data'], true),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function versions(): void
    {
        $user = $this->user('plans.view');
        $plan = $this->accessiblePlan($user, (int) ($_GET['id'] ?? 0));
        $project = $this->accessibleProject($user, (int) $plan['project_id']);
        $this->render('plans/versions', 'إصدارات المخطط | بُنيان', '/plans', $user, [
            'project' => $project,
            'plan' => $plan,
            'versions' => $this->plans->versions((int) $plan['id']),
            'canManage' => in_array('plans.manage', $user['permissions'] ?? [], true),
        ]);
    }

    public function restore(): void
    {
        $user = $this->user('plans.manage');
        $planId = (int) ($_POST['plan_id'] ?? 0);
        $this->guardCsrf('/plans/versions?id=' . $planId);
        $plan = $this->accessiblePlan($user, $planId);
        try {
            $version = $this->service->restore((int) $plan['id'], (int) ($_POST['version_number'] ?? 0), (int) $user['id']);
            $this->activity->record((int) $user['id'], 'plan.restored', 'floor_plan', (int) $plan['id'], ['version' => $version]);
            $this->ok('/plans/editor?id=' . (int) $plan['id'], 'تم استرجاع الإصدار وحفظه كإصدار حالي جديد رقم ' . $version . '.');
        } catch (\Throwable $e) {
            $this->fail('/plans/versions?id=' . $planId, $e);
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

    /** @param array<string,mixed> $user @return array<string,mixed> */
    private function accessiblePlan(array $user, int $id): array
    {
        $plan = $id > 0 ? $this->plans->find($id) : null;
        if ($plan === null) {
            $this->notFound($user);
        }
        $this->accessibleProject($user, (int) $plan['project_id']);
        return $plan;
    }
}
