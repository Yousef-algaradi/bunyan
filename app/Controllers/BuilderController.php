<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Session;
use App\Core\View;
use App\Models\FloorPlan;
use App\Models\Journey;
use App\Models\Project;
use App\Services\BuilderPlanPdfService;
use App\Services\DesignCatalog;
use App\Services\FinalPriceService;
use App\Services\MarketPriceService;
use App\Services\PlanGeneratorService;
use App\Services\PlanValidator;
use InvalidArgumentException;

/**
 * «ابنِ بيتك» — the primary experience. A person builds their own home
 * floor by floor in one full-screen builder; PHP owns generation,
 * validation, market prices, the final price, saving and the printed plan.
 * No budgets, no expenses, no accounting anywhere in this experience.
 */
final class BuilderController extends Controller
{
    private Project $projects;
    private FloorPlan $plans;
    private Journey $journey;

    /** @param array<string,mixed> $config */
    public function __construct(array $config, string $basePath)
    {
        parent::__construct($config, $basePath);
        $this->projects = new Project($this->pdo);
        $this->plans = new FloorPlan($this->pdo);
        $this->journey = new Journey($this->pdo);
    }

    public function index(): void
    {
        $user = $this->user('projects.view');
        MarketPriceService::ensureSeeded($this->pdo);
        $projects = $this->projects->listAccessible($user);
        View::render('builder/index', [
            'basePath' => $this->basePath,
            'title' => 'ابنِ بيتك | بُنيان',
            'currentPath' => '/builder',
            'user' => $user,
            'csrfToken' => Session::csrfToken(),
            'success' => Session::pullFlash('success'),
            'error' => Session::pullFlash('error'),
            'projects' => $projects,
        ], 'layouts/builder');
    }

    public function create(): void
    {
        $user = $this->user('projects.create');
        $this->guardCsrf('/builder');
        try {
            $landLength = $this->dimInput('land_length', 'طول الأرض', 6, 60);
            $landWidth = $this->dimInput('land_width', 'عرض الأرض', 6, 60);
            $floors = max(1, min(3, (int) ($_POST['floors_count'] ?? 2)));
            $setback = max(0.0, min(4.0, (float) ($_POST['setback'] ?? 1.5)));
            $family = (string) ($_POST['family'] ?? 'small');
            $finish = $this->finishLevel((string) ($_POST['finish_level'] ?? 'medium'));
            $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 120);
            if ($name === '') {
                $name = 'بيت العائلة';
            }
            $buildingLength = max(5.0, $landLength - 2 * $setback);
            $buildingWidth = max(5.0, $landWidth - 2 * $setback);
            if ($buildingLength > $landLength || $buildingWidth > $landWidth) {
                throw new InvalidArgumentException('الأرض صغيرة على هذا الارتداد؛ قلّل الارتداد أو كبّر الأرض.');
            }
            $needs = match ($family) {
                'couple' => ['bedrooms' => 2, 'majlis' => 1, 'living_rooms' => 1, 'kitchens' => 1, 'bathrooms' => 2, 'parking' => 1],
                'large' => ['bedrooms' => 5, 'majlis' => 1, 'living_rooms' => 2, 'kitchens' => 1, 'bathrooms' => 4, 'parking' => 1],
                'parents' => ['bedrooms' => 4, 'majlis' => 1, 'living_rooms' => 1, 'kitchens' => 1, 'bathrooms' => 3, 'parking' => 1],
                default => ['bedrooms' => 3, 'majlis' => 1, 'living_rooms' => 1, 'kitchens' => 1, 'bathrooms' => 2, 'parking' => 1],
            };
            $projectId = $this->projects->create([
                'user_id' => (int) $user['id'],
                'assigned_engineer_id' => null,
                'name' => $name,
                'description' => 'بيت بُني في تجربة «ابنِ بيتك».',
                'location' => null,
                'land_area' => round($landLength * $landWidth, 2),
                'land_length' => $landLength,
                'land_width' => $landWidth,
                'floors_count' => $floors,
                'building_area' => round($buildingLength * $buildingWidth, 2),
                'start_date' => null,
                'expected_end_date' => null,
                'status' => 'design',
                'budget_amount' => 0,
                'base_currency' => 'YER',
            ]);
            $this->pdo->prepare('UPDATE projects SET building_length = :l, building_width = :w, finish_level = :f WHERE id = :id')
                ->execute(['l' => $buildingLength, 'w' => $buildingWidth, 'f' => $finish, 'id' => $projectId]);
            $this->journey->saveNeeds($projectId, $needs + ['preferences' => 'family:' . $family]);
            $project = $this->projects->find($projectId) ?? [];
            $plan = (new PlanGeneratorService())->generateBuilderPlan($project, $needs, $floors);
            $validated = (new PlanValidator())->validate($plan);
            $this->plans->create($projectId, null, 'مخطط ' . $name,
                (string) json_encode($validated, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $user['id']);
            $this->activity->record((int) $user['id'], 'builder.house_created', 'project', $projectId, ['floors' => $floors]);
            $this->ok('/builder/show?project_id=' . $projectId, 'بيتك جاهز أمامك. حرّك الغرف وافرشها، والسعر يتحرك معك.');
        } catch (\Throwable $e) {
            $this->fail('/builder', $e);
        }
    }

    public function show(): void
    {
        $user = $this->user('projects.view');
        $project = $this->accessibleProject($user, (int) ($_GET['project_id'] ?? 0));
        [$planRow, $plan] = $this->latestPlan($user, $project);
        MarketPriceService::ensureSeeded($this->pdo);
        $catalog = MarketPriceService::catalog($this->pdo);
        $finish = $this->finishLevel((string) ($project['finish_level'] ?? 'medium'));
        $price = FinalPriceService::price($plan, $catalog, $finish);
        $design = $this->journey->customization((int) $project['id']) ?? Journey::CUSTOMIZATION_DEFAULTS;
        $builderData = [
            'basePath' => $this->basePath,
            'csrf' => Session::csrfToken(),
            'project' => [
                'id' => (int) $project['id'],
                'name' => (string) $project['name'],
                'land_length' => (float) ($project['land_length'] ?? 0),
                'land_width' => (float) ($project['land_width'] ?? 0),
                'building_length' => (float) ($project['building_length'] ?? 0),
                'building_width' => (float) ($project['building_width'] ?? 0),
                'floors_count' => (int) ($project['floors_count'] ?? 1),
                'finish_level' => $finish,
            ],
            'planId' => (int) $planRow['id'],
            'plan' => $plan,
            'design' => $design,
            'palettes' => DesignCatalog::palettes(),
            'furnitureCatalog' => MarketPriceService::furnitureCatalog($catalog),
            'price' => $price,
            'roomTypes' => self::roomTypes(),
        ];
        View::render('builder/show', [
            'basePath' => $this->basePath,
            'title' => 'ابنِ بيتك — ' . $project['name'] . ' | بُنيان',
            'currentPath' => '/builder',
            'user' => $user,
            'csrfToken' => Session::csrfToken(),
            'success' => Session::pullFlash('success'),
            'error' => Session::pullFlash('error'),
            'project' => $project,
            'builderData' => $builderData,
        ], 'layouts/builder');
    }

    public function save(): void
    {
        $user = $this->user('plans.manage');
        $this->guardCsrfJson();
        try {
            $project = $this->accessibleProject($user, (int) ($_POST['project_id'] ?? 0), true);
            $planId = (int) ($_POST['plan_id'] ?? 0);
            $planRow = $this->plans->find($planId);
            if ($planRow === null || (int) $planRow['project_id'] !== (int) $project['id']) {
                throw new InvalidArgumentException('المخطط غير موجود.');
            }
            $plan = $this->planInput();
            $json = (string) json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $version = $this->plans->saveVersion($planId, $json, (int) $user['id'], 'حفظ من باني «ابنِ بيتك»');
            $this->activity->record((int) $user['id'], 'builder.plan_saved', 'project', (int) $project['id'], ['version' => $version]);
            $this->json(['ok' => true, 'version' => $version, 'message' => 'حُفظ بيتك.',
                'price' => $this->priceFor($project, $plan)]);
        } catch (\Throwable $e) {
            $this->jsonError($e);
        }
    }

    public function price(): void
    {
        $user = $this->user('projects.view');
        $this->guardCsrfJson();
        try {
            $project = $this->accessibleProject($user, (int) ($_POST['project_id'] ?? 0), true);
            $finish = $this->finishLevel((string) ($_POST['finish_level'] ?? ($project['finish_level'] ?? 'medium')));
            $this->json(['ok' => true, 'price' => $this->priceFor($project, $this->planInput(), $finish)]);
        } catch (\Throwable $e) {
            $this->jsonError($e);
        }
    }

    public function customize(): void
    {
        $user = $this->user('projects.update');
        $this->guardCsrfJson();
        try {
            $project = $this->accessibleProject($user, (int) ($_POST['project_id'] ?? 0), true);
            $design = DesignCatalog::validate(['palette_key' => (string) ($_POST['palette_key'] ?? 'bunyan')]);
            $this->journey->saveCustomization((int) $project['id'], $design);
            $this->json(['ok' => true, 'design' => $this->journey->customization((int) $project['id'])]);
        } catch (\Throwable $e) {
            $this->jsonError($e);
        }
    }

    public function finish(): void
    {
        $user = $this->user('projects.update');
        $this->guardCsrfJson();
        try {
            $project = $this->accessibleProject($user, (int) ($_POST['project_id'] ?? 0), true);
            $finish = $this->finishLevel((string) ($_POST['finish_level'] ?? 'medium'));
            $this->pdo->prepare('UPDATE projects SET finish_level = :f WHERE id = :id')
                ->execute(['f' => $finish, 'id' => (int) $project['id']]);
            [, $plan] = $this->latestPlan($user, $project);
            $this->json(['ok' => true, 'price' => $this->priceFor($project, $plan, $finish)]);
        } catch (\Throwable $e) {
            $this->jsonError($e);
        }
    }

    public function updatePrices(): void
    {
        $user = $this->user('projects.update');
        $this->guardCsrfJson();
        try {
            $project = $this->accessibleProject($user, (int) ($_POST['project_id'] ?? 0), true);
            $result = MarketPriceService::updateFromInternet($this->pdo);
            [, $plan] = $this->latestPlan($user, $project);
            $this->activity->record((int) $user['id'], 'builder.prices_update', 'project', (int) $project['id'], $result);
            $this->json(['ok' => (bool) ($result['ok'] ?? false),
                'message' => (string) ($result['message'] ?? ''),
                'price' => $this->priceFor($project, $plan)]);
        } catch (\Throwable $e) {
            $this->jsonError($e);
        }
    }

    public function planPrint(): void
    {
        $user = $this->user('projects.view');
        $project = $this->accessibleProject($user, (int) ($_GET['project_id'] ?? 0));
        [, $plan] = $this->latestPlan($user, $project);
        $finish = $this->finishLevel((string) ($project['finish_level'] ?? 'medium'));
        View::render('builder/print', [
            'basePath' => $this->basePath,
            'title' => 'مخطط ' . $project['name'] . ' | بُنيان',
            'currentPath' => '/builder',
            'user' => $user,
            'csrfToken' => Session::csrfToken(),
            'project' => $project,
            'plan' => $plan,
            'price' => $this->priceFor($project, $plan, $finish),
            'roomsTable' => self::roomsTable($plan),
            'design' => $this->journey->customization((int) $project['id']) ?? Journey::CUSTOMIZATION_DEFAULTS,
        ], 'layouts/builder');
    }

    public function planPdf(): void
    {
        $user = $this->user('projects.view');
        $project = $this->accessibleProject($user, (int) ($_GET['project_id'] ?? 0));
        [, $plan] = $this->latestPlan($user, $project);
        $finish = $this->finishLevel((string) ($project['finish_level'] ?? 'medium'));
        $pdf = (new BuilderPlanPdfService())->pdf($project, $plan, $this->priceFor($project, $plan, $finish));
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="bunyan-plan-' . (int) $project['id'] . '.pdf"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
    }

    /** @return array<int,array{key:string,title:string,min_w:float,min_d:float}> */
    public static function roomTypes(): array
    {
        return [
            ['key' => 'majlis', 'title' => 'مجلس', 'min_w' => 3.5, 'min_d' => 3.0],
            ['key' => 'living', 'title' => 'صالة', 'min_w' => 3.5, 'min_d' => 3.0],
            ['key' => 'kitchen', 'title' => 'مطبخ', 'min_w' => 2.5, 'min_d' => 2.5],
            ['key' => 'bedroom', 'title' => 'غرفة نوم', 'min_w' => 3.0, 'min_d' => 3.0],
            ['key' => 'children', 'title' => 'غرفة أطفال', 'min_w' => 2.8, 'min_d' => 2.8],
            ['key' => 'bathroom', 'title' => 'حمّام', 'min_w' => 1.5, 'min_d' => 2.0],
            ['key' => 'office', 'title' => 'مكتب', 'min_w' => 2.5, 'min_d' => 2.5],
            ['key' => 'storage', 'title' => 'مخزن', 'min_w' => 1.5, 'min_d' => 1.5],
            ['key' => 'balcony', 'title' => 'شرفة', 'min_w' => 2.0, 'min_d' => 1.2],
            ['key' => 'laundry', 'title' => 'غسيل', 'min_w' => 1.5, 'min_d' => 1.5],
        ];
    }

    /** @param array<string,mixed> $plan @return array<int,array{floor:string,rooms:array<int,array{name:string,width:float,depth:float,area:float}>}> */
    public static function roomsTable(array $plan): array
    {
        $out = [];
        foreach ((array) ($plan['floors'] ?? []) as $floor) {
            $rooms = [];
            foreach ((array) ($floor['rooms'] ?? []) as $room) {
                $w = (float) ($room['width'] ?? 0);
                $d = (float) ($room['depth'] ?? 0);
                $rooms[] = ['name' => (string) ($room['name'] ?? 'غرفة'), 'width' => $w, 'depth' => $d,
                    'area' => round($w * $d, 2)];
            }
            $out[] = ['floor' => (string) ($floor['name'] ?? 'طابق'), 'rooms' => $rooms];
        }
        return $out;
    }

    /** @param array<string,mixed> $user @return array<string,mixed> */
    private function accessibleProject(array $user, int $projectId, bool $json = false): array
    {
        $project = $projectId > 0 ? $this->projects->find($projectId) : null;
        if ($project === null || !Project::canAccess($user, $project)) {
            if ($json) {
                throw new InvalidArgumentException('البيت غير موجود.');
            }
            $this->notFound($user);
        }
        return $project;
    }

    /**
     * Latest saved plan, generating and saving a builder plan first when the
     * project has none (e.g. the demo project created before the builder).
     * @param array<string,mixed> $user @param array<string,mixed> $project
     * @return array{0:array<string,mixed>,1:array<string,mixed>}
     */
    private function latestPlan(array $user, array $project): array
    {
        $plans = $this->plans->listForProject((int) $project['id']);
        if ($plans === []) {
            $needs = $this->journey->needs((int) $project['id'])
                ?? ['bedrooms' => 3, 'majlis' => 1, 'living_rooms' => 1, 'kitchens' => 1, 'bathrooms' => 2, 'parking' => 1];
            if (empty($project['building_length']) || empty($project['building_width'])) {
                $area = (float) ($project['building_area'] ?? 120);
                $landL = (float) ($project['land_length'] ?? 15);
                $landW = (float) ($project['land_width'] ?? 12);
                $ratio = $landW > 0 ? $landL / $landW : 1.2;
                $w = min($landL - 1.0, sqrt(max(25.0, $area) * $ratio));
                $d = min($landW - 1.0, max(25.0, $area) / max(1.0, $w));
                $project['building_length'] = round($w, 2);
                $project['building_width'] = round($d, 2);
                $this->pdo->prepare('UPDATE projects SET building_length = :l, building_width = :w WHERE id = :id')
                    ->execute(['l' => $project['building_length'], 'w' => $project['building_width'], 'id' => (int) $project['id']]);
            }
            $plan = (new PlanValidator())->validate(
                (new PlanGeneratorService())->generateBuilderPlan($project, $needs, max(1, (int) ($project['floors_count'] ?? 1)))
            );
            $id = $this->plans->create((int) $project['id'], null, 'مخطط ' . $project['name'],
                (string) json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $user['id']);
            return [$this->plans->find($id) ?? ['id' => $id], $plan];
        }
        $row = $plans[0];
        $plan = json_decode((string) $row['plan_data'], true);
        return [$row, is_array($plan) ? (new PlanValidator())->validate($plan) : ['floors' => []]];
    }

    /** @param array<string,mixed> $project @param array<string,mixed> $plan @return array<string,mixed> */
    private function priceFor(array $project, array $plan, ?string $finish = null): array
    {
        MarketPriceService::ensureSeeded($this->pdo);
        return FinalPriceService::price($plan, MarketPriceService::catalog($this->pdo),
            $finish ?? $this->finishLevel((string) ($project['finish_level'] ?? 'medium')));
    }

    /** @return array<string,mixed> validated plan from POST */
    private function planInput(): array
    {
        $raw = (string) ($_POST['plan_json'] ?? '');
        if ($raw === '' || strlen($raw) > 2_000_000) {
            throw new InvalidArgumentException('بيانات المخطط غير صالحة.');
        }
        $plan = json_decode($raw, true);
        if (!is_array($plan)) {
            throw new InvalidArgumentException('بيانات المخطط غير صالحة.');
        }
        return (new PlanValidator())->validate($plan);
    }

    private function finishLevel(string $value): string
    {
        return in_array($value, ['economic', 'medium', 'luxury'], true) ? $value : 'medium';
    }

    private function dimInput(string $field, string $label, float $min, float $max): float
    {
        $value = (float) ($_POST[$field] ?? 0);
        if ($value < $min || $value > $max) {
            throw new InvalidArgumentException($label . ' يجب أن يكون بين ' . $min . ' و' . $max . ' متر.');
        }
        return round($value, 2);
    }

    private function guardCsrfJson(): void
    {
        if (!Session::validateCsrf($_POST['_csrf_token'] ?? null)) {
            http_response_code(419);
            $this->json(['ok' => false, 'message' => 'انتهت صلاحية الجلسة. حدّث الصفحة وحاول مرة أخرى.']);
            exit;
        }
    }

    /** @param array<string,mixed> $data */
    private function json(array $data): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function jsonError(\Throwable $e): void
    {
        http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
        $this->json(['ok' => false,
            'message' => $e instanceof InvalidArgumentException ? $e->getMessage() : 'تعذر تنفيذ العملية الآن.']);
    }
}
