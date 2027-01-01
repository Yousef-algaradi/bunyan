<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Finance;
use App\Models\Project;
use App\Models\ProjectStructure;
use App\Services\AreaService;
use App\Services\CurrencyService;
use App\Services\FinanceService;
use App\Services\ProjectService;
use InvalidArgumentException;

final class ProjectsController extends Controller
{
    private Project $projects;
    private ProjectStructure $structure;
    private ProjectService $service;
    private Finance $finance;

    /** @param array<string,mixed> $config */
    public function __construct(array $config, string $basePath)
    {
        parent::__construct($config, $basePath);
        $this->projects = new Project($this->pdo);
        $this->structure = new ProjectStructure($this->pdo);
        $this->finance = new Finance($this->pdo);
        $this->service = new ProjectService($this->pdo, $this->projects, $this->finance);
    }

    public function index(): void
    {
        $user = $this->user('projects.view');
        $search = (string) ($_GET['q'] ?? '');
        $status = (string) ($_GET['status'] ?? '');
        $this->render('projects/index', 'المشاريع | بُنيان', '/projects', $user, [
            'projects' => $this->projects->listAccessible($user, $search, $status),
            'search' => $search,
            'status' => $status,
            'canCreate' => in_array('projects.create', $user['permissions'] ?? [], true),
        ]);
    }

    public function create(): void
    {
        $user = $this->user('projects.create');
        $this->render('projects/form', 'مشروع جديد | بُنيان', '/projects', $user, [
            'project' => null,
            'engineers' => $this->projects->engineers(),
            'action' => '/projects/store',
        ]);
    }

    public function store(): void
    {
        $user = $this->user('projects.create');
        $this->guardCsrf('/projects/create');
        try {
            $id = $this->service->create($user, $_POST);
            $this->activity->record((int) $user['id'], 'project.created', 'project', $id, ['name' => (string) ($_POST['name'] ?? '')]);
            $this->ok('/projects/show?id=' . $id, 'تم إنشاء المشروع ومراحل البناء الافتراضية.');
        } catch (\Throwable $e) {
            $this->fail('/projects/create', $e);
        }
    }

    public function show(): void
    {
        $user = $this->user('projects.view');
        $project = $this->accessibleProject($user, (int) ($_GET['id'] ?? 0));
        $summary = (new FinanceService($this->pdo, $this->finance, new CurrencyService($this->pdo)))->summary($project);
        $this->render('projects/show', $project['name'] . ' | بُنيان', '/projects', $user, [
            'project' => $project,
            'buildings' => $this->structure->tree((int) $project['id']),
            'summary' => $summary,
            'stages' => $summary['stage_costs'],
            'canManage' => Project::canManage($user, $project),
            'canUpdate' => in_array('projects.update', $user['permissions'] ?? [], true),
        ]);
    }

    public function edit(): void
    {
        $user = $this->user('projects.update');
        $project = $this->accessibleProject($user, (int) ($_GET['id'] ?? 0));
        if (!Project::canManage($user, $project)) {
            $this->forbidden($user);
        }
        $this->render('projects/form', 'تعديل المشروع | بُنيان', '/projects', $user, [
            'project' => $project,
            'engineers' => $this->projects->engineers(),
            'action' => '/projects/update?id=' . (int) $project['id'],
        ]);
    }

    public function update(): void
    {
        $user = $this->user('projects.update');
        $id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
        $this->guardCsrf('/projects/edit?id=' . $id);
        $project = $this->accessibleProject($user, $id);
        if (!Project::canManage($user, $project)) {
            $this->forbidden($user);
        }
        try {
            $this->service->update($project, $_POST);
            $this->activity->record((int) $user['id'], 'project.updated', 'project', $id);
            $this->ok('/projects/show?id=' . $id, 'تم حفظ تعديلات المشروع.');
        } catch (\Throwable $e) {
            $this->fail('/projects/edit?id=' . $id, $e);
        }
    }

    public function archive(): void
    {
        $user = $this->user('projects.delete');
        $id = (int) ($_POST['id'] ?? 0);
        $this->guardCsrf('/projects/show?id=' . $id);
        $project = $this->accessibleProject($user, $id);
        if (!Project::canManage($user, $project)) {
            $this->forbidden($user);
        }
        $this->projects->archive($id);
        $this->activity->record((int) $user['id'], 'project.archived', 'project', $id);
        $this->ok('/projects?status=archived', 'تمت أرشفة المشروع. بياناته محفوظة ويمكن عرضها من تصفية المؤرشفة.');
    }

    public function delete(): void
    {
        $user = $this->user('projects.delete');
        $id = (int) ($_POST['id'] ?? 0);
        $this->guardCsrf('/projects/show?id=' . $id);
        $project = $this->accessibleProject($user, $id);
        if (!Project::canManage($user, $project)) {
            $this->forbidden($user);
        }
        try {
            $this->service->delete($project, ($_POST['confirm_delete'] ?? '') === '1');
            $this->activity->record((int) $user['id'], 'project.deleted', 'project', $id, ['name' => (string) $project['name']]);
            $this->ok('/projects', 'تم حذف المشروع نهائياً.');
        } catch (\Throwable $e) {
            $this->fail('/projects/show?id=' . $id, $e);
        }
    }

    /** Buildings/floors/rooms create-update-delete via action field. */
    public function structure(): void
    {
        $user = $this->user('projects.update');
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $this->guardCsrf('/projects/show?id=' . $projectId);
        $project = $this->accessibleProject($user, $projectId);
        $back = '/projects/show?id=' . $projectId;
        try {
            $action = (string) ($_POST['action'] ?? '');
            $name = trim((string) ($_POST['name'] ?? ''));
            if (!str_contains($action, 'delete') && mb_strlen($name) < 1) {
                throw new InvalidArgumentException('الاسم مطلوب.');
            }
            switch ($action) {
                case 'building_create':
                    $id = $this->structure->createBuilding($projectId, $name, (string) ($_POST['description'] ?? ''));
                    $this->activity->record((int) $user['id'], 'building.created', 'building', $id, ['project_id' => $projectId]);
                    break;
                case 'building_update':
                    $id = $this->ownedId((int) ($_POST['id'] ?? 0), $this->structure->buildingProject((int) ($_POST['id'] ?? 0))['project_id'] ?? null, $projectId, $user);
                    $this->structure->updateBuilding($id, $name, (string) ($_POST['description'] ?? ''));
                    $this->activity->record((int) $user['id'], 'building.updated', 'building', $id, ['project_id' => $projectId]);
                    break;
                case 'building_delete':
                    $id = $this->ownedId((int) ($_POST['id'] ?? 0), $this->structure->buildingProject((int) ($_POST['id'] ?? 0))['project_id'] ?? null, $projectId, $user);
                    $this->structure->deleteBuilding($id);
                    $this->activity->record((int) $user['id'], 'building.deleted', 'building', $id, ['project_id' => $projectId]);
                    break;
                case 'floor_create':
                    $buildingId = (int) ($_POST['building_id'] ?? 0);
                    $this->ownedId($buildingId, $this->structure->buildingProject($buildingId)['project_id'] ?? null, $projectId, $user);
                    [$number, $height, $area] = $this->floorInput();
                    $id = $this->structure->createFloor($buildingId, $name, $number, $height, $area);
                    $this->activity->record((int) $user['id'], 'floor.created', 'floor', $id, ['project_id' => $projectId]);
                    break;
                case 'floor_update':
                    $id = $this->ownedId((int) ($_POST['id'] ?? 0), $this->structure->floorProjectId((int) ($_POST['id'] ?? 0)), $projectId, $user);
                    [$number, $height, $area] = $this->floorInput();
                    $this->structure->updateFloor($id, $name, $number, $height, $area);
                    $this->activity->record((int) $user['id'], 'floor.updated', 'floor', $id, ['project_id' => $projectId]);
                    break;
                case 'floor_delete':
                    $id = $this->ownedId((int) ($_POST['id'] ?? 0), $this->structure->floorProjectId((int) ($_POST['id'] ?? 0)), $projectId, $user);
                    $this->structure->deleteFloor($id);
                    $this->activity->record((int) $user['id'], 'floor.deleted', 'floor', $id, ['project_id' => $projectId]);
                    break;
                case 'room_create':
                    $floorId = (int) ($_POST['floor_id'] ?? 0);
                    $this->ownedId($floorId, $this->structure->floorProjectId($floorId), $projectId, $user);
                    [$length, $width, $height] = $this->roomInput();
                    $id = $this->structure->createRoom($floorId, $name, $length, $width, $height);
                    $this->activity->record((int) $user['id'], 'room.created', 'room', $id, ['project_id' => $projectId, 'area' => AreaService::roomArea($length, $width)]);
                    break;
                case 'room_update':
                    $id = $this->ownedId((int) ($_POST['id'] ?? 0), $this->structure->roomProjectId((int) ($_POST['id'] ?? 0)), $projectId, $user);
                    [$length, $width, $height] = $this->roomInput();
                    $this->structure->updateRoom($id, $name, $length, $width, $height);
                    $this->activity->record((int) $user['id'], 'room.updated', 'room', $id, ['project_id' => $projectId, 'area' => AreaService::roomArea($length, $width)]);
                    break;
                case 'room_delete':
                    $id = $this->ownedId((int) ($_POST['id'] ?? 0), $this->structure->roomProjectId((int) ($_POST['id'] ?? 0)), $projectId, $user);
                    $this->structure->deleteRoom($id);
                    $this->activity->record((int) $user['id'], 'room.deleted', 'room', $id, ['project_id' => $projectId]);
                    break;
                default:
                    throw new InvalidArgumentException('عملية غير معروفة.');
            }
            $this->ok($back, 'تم حفظ بيانات المبنى والطوابق والغرف.');
        } catch (\Throwable $e) {
            $this->fail($back, $e, 'تعذر حفظ بيانات الهيكل. تحقق من عدم تكرار رقم الطابق داخل نفس المبنى.');
        }
    }

    /** @return array{0:int,1:float,2:?float} */
    private function floorInput(): array
    {
        $number = filter_var($_POST['floor_number'] ?? 0, FILTER_VALIDATE_INT);
        if ($number === false || $number < -5 || $number > 200) {
            throw new InvalidArgumentException('رقم الطابق غير صالح.');
        }
        $height = (float) ($_POST['height'] ?? 3.2);
        AreaService::assertDimension($height, 'ارتفاع الطابق');
        $area = ($_POST['area'] ?? '') === '' ? null : (float) $_POST['area'];
        if ($area !== null && $area <= 0) {
            throw new InvalidArgumentException('مساحة الطابق يجب أن تكون أكبر من صفر.');
        }
        return [$number, $height, $area];
    }

    /** @return array{0:float,1:float,2:float} */
    private function roomInput(): array
    {
        return [(float) ($_POST['length_m'] ?? 0), (float) ($_POST['width_m'] ?? 0), (float) ($_POST['height_m'] ?? 3.2)];
    }

    private function ownedId(int $id, mixed $ownerProjectId, int $projectId, array $user): int
    {
        if ($id <= 0 || (int) $ownerProjectId !== $projectId) {
            $this->forbidden($user);
        }
        return $id;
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
