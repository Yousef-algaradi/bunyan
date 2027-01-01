<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\FloorPlan;
use App\Models\Journey;
use App\Models\Material;
use App\Models\Project;
use App\Services\AssistantService;
use App\Services\DesignCatalog;
use App\Services\JourneyService;
use App\Services\PlanGeneratorService;
use App\Services\PlanValidator;
use InvalidArgumentException;

/**
 * Home-building journey: needs, generated plan suggestions, design
 * customization and the local rules-based assistant. All state is stored
 * per project in the database (migration 008); stage completion is derived
 * from real project data by JourneyService.
 */
final class JourneyController extends Controller
{
    private Project $projects;
    private Journey $journey;
    private JourneyService $journeyService;
    private FloorPlan $plans;

    /** @param array<string,mixed> $config */
    public function __construct(array $config, string $basePath)
    {
        parent::__construct($config, $basePath);
        $this->projects = new Project($this->pdo);
        $this->journey = new Journey($this->pdo);
        $this->journeyService = new JourneyService($this->pdo, $this->journey);
        $this->plans = new FloorPlan($this->pdo);
    }

    public function index(): void
    {
        $user = $this->user('projects.view');
        if ((int) ($_GET['project_id'] ?? 0) <= 0) {
            $this->ok('/projects', 'اختر مشروعاً ثم افتح «رحلة بناء المنزل» من صفحته.');
        }
        $project = $this->accessibleProject($user, (int) ($_GET['project_id'] ?? 0));
        $pid = (int) $project['id'];
        $journey = $this->journeyService->syncProgress($pid);
        $needs = $this->journey->needs($pid);
        $plans = $this->plans->listForProject($pid);
        $latestPlanId = $plans !== [] ? (int) $plans[0]['id'] : null;
        $suggestions = $this->assistantSuggestions($project, $needs, $journey['stages'] ?? $journey);
        $this->render('journey/index', 'رحلة بناء المنزل | بُنيان', '/journey', $user, [
            'project' => $project,
            'journey' => $journey,
            'needs' => $needs,
            'latestPlanId' => $latestPlanId,
            'assistant' => $suggestions,
            'canManage' => Project::canManage($user, $project)
                || in_array('projects.update', $user['permissions'] ?? [], true),
        ]);
    }

    public function saveNeeds(): void
    {
        $user = $this->user('projects.update');
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $this->guardCsrf('/journey?project_id=' . $projectId);
        $project = $this->accessibleProject($user, $projectId);
        try {
            $needs = [
                'bedrooms' => $this->countInput('bedrooms', 'غرف النوم', 0, 12),
                'majlis' => $this->countInput('majlis', 'المجالس', 0, 4),
                'living_rooms' => $this->countInput('living_rooms', 'الصالات', 0, 4),
                'kitchens' => $this->countInput('kitchens', 'المطابخ', 0, 3),
                'bathrooms' => $this->countInput('bathrooms', 'الحمامات', 0, 8),
                'parking' => (($_POST['parking'] ?? '') === '1') ? 1 : 0,
                'preferences' => mb_substr(trim((string) ($_POST['preferences'] ?? '')), 0, 1000) ?: null,
            ];
            if ($needs['bedrooms'] + $needs['majlis'] + $needs['living_rooms'] < 1) {
                throw new InvalidArgumentException('حدد غرفة نوم أو مجلساً أو صالة واحدة على الأقل.');
            }
            $this->journey->saveNeeds((int) $project['id'], $needs);
            $this->journeyService->syncProgress((int) $project['id']);
            $this->activity->record((int) $user['id'], 'journey.needs_saved', 'project', (int) $project['id'], $needs);
            $this->ok('/journey/suggestions?project_id=' . (int) $project['id'], 'تم حفظ احتياجات منزلك. هذه مخططات مقترحة بناءً عليها.');
        } catch (\Throwable $e) {
            $this->fail('/journey?project_id=' . $projectId, $e);
        }
    }

    public function suggestions(): void
    {
        $user = $this->user('plans.view');
        $project = $this->accessibleProject($user, (int) ($_GET['project_id'] ?? 0));
        $pid = (int) $project['id'];
        $needs = $this->journey->needs($pid);
        if ($needs === null) {
            $this->ok('/journey?project_id=' . $pid, 'أدخل احتياجات المنزل أولاً حتى نقترح مخططات مناسبة.');
        }
        $options = (new PlanGeneratorService())->generate($project, $needs);
        $validator = new PlanValidator();
        foreach ($options as $i => $option) {
            // Every generated option must pass the same server validation as
            // a hand-drawn plan before it is offered for adoption.
            $options[$i]['plan'] = $validator->validate($option['plan']);
        }
        $this->render('journey/suggestions', 'مخططات مقترحة | بُنيان', '/journey', $user, [
            'project' => $project,
            'needs' => $needs,
            'options' => $options,
            'canManage' => in_array('plans.manage', $user['permissions'] ?? [], true),
        ]);
    }

    public function adopt(): void
    {
        $user = $this->user('plans.manage');
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $this->guardCsrf('/journey/suggestions?project_id=' . $projectId);
        $project = $this->accessibleProject($user, $projectId);
        try {
            $needs = $this->journey->needs($projectId);
            if ($needs === null) {
                throw new InvalidArgumentException('أدخل احتياجات المنزل أولاً.');
            }
            $key = (string) ($_POST['option_key'] ?? '');
            $chosen = null;
            foreach ((new PlanGeneratorService())->generate($project, $needs) as $option) {
                if (($option['key'] ?? '') === $key) {
                    $chosen = $option;
                    break;
                }
            }
            if ($chosen === null) {
                throw new InvalidArgumentException('الخيار المطلوب غير موجود؛ حدّث صفحة الاقتراحات وحاول مرة أخرى.');
            }
            $validated = (new PlanValidator())->validate($chosen['plan']);
            $json = json_encode($validated, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $planId = $this->plans->create(
                $projectId,
                null,
                'مخطط مقترح — ' . (string) $chosen['title'],
                (string) $json,
                (int) $user['id']
            );
            $this->journeyService->syncProgress($projectId);
            $this->activity->record((int) $user['id'], 'journey.plan_adopted', 'floor_plan', $planId, [
                'project_id' => $projectId, 'option' => $key,
            ]);
            $this->ok('/plans/editor?id=' . $planId, 'تم اعتماد المخطط المقترح وحفظه كمخطط فعلي. عدّله بحرية في المحرر ثم احفظ.');
        } catch (\Throwable $e) {
            $this->fail('/journey/suggestions?project_id=' . $projectId, $e);
        }
    }

    public function customize(): void
    {
        $user = $this->user('projects.view');
        $project = $this->accessibleProject($user, (int) ($_GET['project_id'] ?? 0));
        $pid = (int) $project['id'];
        $plans = $this->plans->listForProject($pid);
        $this->render('journey/customize', 'تخصيص تصميم المنزل | بُنيان', '/journey', $user, [
            'project' => $project,
            'design' => $this->journey->customization($pid),
            'palettes' => DesignCatalog::palettes(),
            'options' => DesignCatalog::options(),
            'latestPlanId' => $plans !== [] ? (int) $plans[0]['id'] : null,
            'canManage' => in_array('projects.update', $user['permissions'] ?? [], true),
        ]);
    }

    public function saveCustomization(): void
    {
        $user = $this->user('projects.update');
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $this->guardCsrf('/journey/customize?project_id=' . $projectId);
        $project = $this->accessibleProject($user, $projectId);
        try {
            $design = DesignCatalog::validate($_POST);
            $this->journey->saveCustomization($projectId, $design);
            $this->journeyService->syncProgress($projectId);
            $this->activity->record((int) $user['id'], 'journey.design_saved', 'project', $projectId, $design);
            $plans = $this->plans->listForProject($projectId);
            if ($plans !== []) {
                $this->ok('/plans/3d?id=' . (int) $plans[0]['id'], 'تم حفظ التخصيص وانعكس على العرض ثلاثي الأبعاد.');
            }
            $this->ok('/journey?project_id=' . $projectId, 'تم حفظ تخصيص التصميم. سيظهر في العرض ثلاثي الأبعاد عند إنشاء مخطط.');
        } catch (\Throwable $e) {
            $this->fail('/journey/customize?project_id=' . $projectId, $e);
        }
    }

    public function assistantAction(): void
    {
        $user = $this->user('projects.update');
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $this->guardCsrf('/journey?project_id=' . $projectId);
        $this->accessibleProject($user, $projectId);
        $key = mb_substr(trim((string) ($_POST['suggestion_key'] ?? '')), 0, 80);
        $action = (string) ($_POST['action'] ?? '');
        if ($key !== '' && in_array($action, ['accepted', 'dismissed'], true)) {
            $this->journey->recordAssistantAction($projectId, (int) $user['id'], $key, $action);
            $this->activity->record((int) $user['id'], 'journey.assistant_' . $action, 'project', $projectId, ['key' => $key]);
        }
        $this->ok('/journey?project_id=' . $projectId, $action === 'dismissed' ? 'تم تجاهل الاقتراح.' : 'تم تسجيل قبول الاقتراح.');
    }

    /**
     * @param array<string,mixed> $project
     * @param array<string,mixed>|null $needs
     * @param array<int,array<string,mixed>> $stages
     * @return array<int,array<string,mixed>>
     */
    private function assistantSuggestions(array $project, ?array $needs, array $stages): array
    {
        $pid = (int) $project['id'];
        $context = [];
        $prices = (new Material($this->pdo))->recentPrices(30);
        $context['materials'] = array_map(static fn (array $row): array => [
            'name' => (string) ($row['material_name'] ?? $row['name'] ?? ''),
            'price' => (float) ($row['price'] ?? 0),
            'currency' => (string) ($row['currency'] ?? ''),
        ], $prices);
        $plans = $this->plans->listForProject($pid);
        if ($plans !== []) {
            $plan = $this->plans->find((int) $plans[0]['id']);
            $data = json_decode((string) ($plan['plan_data'] ?? ''), true);
            $rooms = [];
            foreach (($data['floors'] ?? []) as $floor) {
                foreach (($floor['rooms'] ?? []) as $room) {
                    $rooms[] = $room;
                }
            }
            $context['rooms'] = $rooms;
        }
        $dismissed = $this->journey->assistantActions($pid);
        $all = (new AssistantService())->suggestions($project, $needs, $stages, $context);
        return array_values(array_filter(
            $all,
            static fn (array $s): bool => ($dismissed[$s['key']] ?? '') !== 'dismissed'
        ));
    }

    private function countInput(string $field, string $label, int $min, int $max): int
    {
        $value = filter_var($_POST[$field] ?? null, FILTER_VALIDATE_INT);
        if ($value === false || $value < $min || $value > $max) {
            throw new InvalidArgumentException('عدد ' . $label . ' يجب أن يكون بين ' . $min . ' و' . $max . '.');
        }
        return $value;
    }

    /** @return array<string,mixed> */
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
