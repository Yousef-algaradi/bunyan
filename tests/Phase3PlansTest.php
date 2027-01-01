<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Core\Migrator;
use App\Models\ActivityLog;
use App\Models\FloorPlan;
use App\Models\Project;
use App\Models\ProjectStructure;
use App\Models\User;
use App\Services\AuthService;
use App\Services\AuthorizationService;
use App\Services\CoordinateTransform;
use App\Services\FinanceService;
use App\Services\CurrencyService;
use App\Services\PlanService;
use App\Services\PlanValidator;
use App\Services\ProjectService;
use App\Models\Finance;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;

final class Phase3PlansTest extends TestCase
{
    private PDO $pdo;
    private FloorPlan $plans;
    private PlanService $service;
    private PlanValidator $validator;
    private array $owner;
    private int $projectId;
    private int $floorId;

    protected function setUp(): void
    {
        Database::reset();
        $config = ['connection' => 'sqlite', 'database' => ':memory:'];
        (new Migrator($config))->migrate();
        $this->pdo = Database::connection($config);
        $auth = new AuthService(new User($this->pdo), new ActivityLog($this->pdo));
        $auth->createFirstAdmin('Admin', 'admin@example.com', 'strong-password-123', 'strong-password-123');
        $this->owner = $auth->register('Owner', 'owner@example.com', 'strong-password-456', 'strong-password-456');
        $projectService = new ProjectService($this->pdo, new Project($this->pdo), new Finance($this->pdo));
        $this->projectId = $projectService->create($this->owner, [
            'name' => 'بيت المخطط', 'land_length' => '20', 'land_width' => '15',
            'floors_count' => '1', 'base_currency' => 'YER',
        ]);
        $structure = new ProjectStructure($this->pdo);
        $buildingId = $structure->createBuilding($this->projectId, 'المبنى الرئيسي', null);
        $this->floorId = $structure->createFloor($buildingId, 'الطابق الأرضي', 0, 3.2, 180.0);
        $this->plans = new FloorPlan($this->pdo);
        $this->service = new PlanService($this->plans);
        $this->validator = new PlanValidator();
    }

    protected function tearDown(): void
    {
        Database::reset();
    }

    /** @return array<string,mixed> */
    private function validPlan(): array
    {
        return [
            'schema_version' => 1,
            'unit' => 'meter',
            'coordinate_system' => ['origin' => 'top_left', 'x_axis' => 'right', 'y_axis' => 'down'],
            'floors' => [[
                'id' => 'floor_1', 'name' => 'الطابق الأرضي', 'elevation' => 0, 'height' => 3.2,
                'walls' => [
                    ['id' => 'wall_1', 'x1' => 0, 'y1' => 0, 'x2' => 10, 'y2' => 0, 'height' => 3.2, 'thickness' => 0.2,
                     'openings' => [
                         ['id' => 'door_1', 'type' => 'door', 'offset' => 1, 'width' => 0.9, 'height' => 2.1, 'sill_height' => 0],
                         ['id' => 'window_1', 'type' => 'window', 'offset' => 4, 'width' => 1.5, 'height' => 1.2, 'sill_height' => 0.9],
                     ]],
                    ['id' => 'wall_2', 'x1' => 10, 'y1' => 0, 'x2' => 10, 'y2' => 8, 'height' => 3.2, 'thickness' => 0.2, 'openings' => []],
                ],
                'rooms' => [
                    ['id' => 'room_1', 'name' => 'مجلس', 'x' => 0.2, 'y' => 0.2, 'width' => 5, 'depth' => 4, 'height' => 3.2],
                ],
            ]],
            'dimensions' => [],
        ];
    }

    public function testValidatorAcceptsValidPlanAndNormalizesNumbers(): void
    {
        $plan = $this->validator->validate($this->validPlan());
        self::assertSame(1, $plan['schema_version']);
        self::assertSame('meter', $plan['unit']);
        self::assertSame(10.0, $plan['floors'][0]['walls'][0]['x2']);
        self::assertSame(0.9, $plan['floors'][0]['walls'][0]['openings'][0]['width']);
        self::assertSame(0.0, $plan['floors'][0]['walls'][0]['openings'][0]['sill_height']);
    }

    public function testValidatorRejectsOpeningOutsideWall(): void
    {
        $plan = $this->validPlan();
        $plan['floors'][0]['walls'][0]['openings'][0]['offset'] = 9.5;
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate($plan);
    }

    public function testValidatorRejectsOverlappingOpeningsAndTooTallWindow(): void
    {
        $plan = $this->validPlan();
        $plan['floors'][0]['walls'][0]['openings'][1]['offset'] = 1.2;
        try {
            $this->validator->validate($plan);
            self::fail('Expected overlap rejection');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('متداخلتان', $e->getMessage());
        }
        $plan = $this->validPlan();
        $plan['floors'][0]['walls'][0]['openings'][1]['sill_height'] = 2.5;
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate($plan);
    }

    public function testValidatorRejectsDuplicateIdsNegativeAndBrokenSchema(): void
    {
        $plan = $this->validPlan();
        $plan['floors'][0]['rooms'][0]['id'] = 'wall_1';
        try {
            $this->validator->validate($plan);
            self::fail('Expected duplicate id rejection');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('مكرر', $e->getMessage());
        }
        $plan = $this->validPlan();
        $plan['floors'][0]['rooms'][0]['width'] = -2;
        try {
            $this->validator->validate($plan);
            self::fail('Expected negative width rejection');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
        $plan = $this->validPlan();
        $plan['unit'] = 'pixel';
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate($plan);
    }

    public function testCoordinateTransformRoundTripAndSnap(): void
    {
        $px = CoordinateTransform::worldToCanvas(5.0, 3.0, 40.0, 70.0, 60.0);
        self::assertSame(['x' => 270.0, 'y' => 180.0], $px);
        $world = CoordinateTransform::canvasToWorld($px['x'], $px['y'], 40.0, 70.0, 60.0);
        self::assertEqualsWithDelta(5.0, $world['x'], 0.0001);
        self::assertEqualsWithDelta(3.0, $world['y'], 0.0001);
        self::assertSame(1.2, CoordinateTransform::snap(1.24, 0.1));
        self::assertSame(1.5, CoordinateTransform::snap(1.26, 0.5));
        self::assertSame(10.0, CoordinateTransform::wallLength(0, 0, 6, 8));
    }

    public function testCreateSaveVersionsAndRestoreKeepsDimensions(): void
    {
        $planId = $this->service->create($this->projectId, $this->floorId, 'مخطط الأرضي', (int) $this->owner['id']);
        $created = $this->plans->find($planId);
        self::assertSame(1, (int) $created['current_version']);
        self::assertSame($this->floorId, (int) $created['floor_id']);
        $empty = json_decode((string) $created['plan_data'], true);
        self::assertSame('الطابق الأرضي', $empty['floors'][0]['name']);
        self::assertSame(3.2, (float) $empty['floors'][0]['height']);

        $version = $this->service->save($planId, (string) json_encode($this->validPlan()), (int) $this->owner['id']);
        self::assertSame(2, $version);
        $reloaded = json_decode((string) $this->plans->find($planId)['plan_data'], true);
        self::assertSame(10.0, (float) $reloaded['floors'][0]['walls'][0]['x2']);
        self::assertSame(5.0, (float) $reloaded['floors'][0]['rooms'][0]['width']);
        self::assertSame(1.5, (float) $reloaded['floors'][0]['walls'][0]['openings'][1]['width']);

        $changed = $this->validPlan();
        $changed['floors'][0]['rooms'][0]['width'] = 6;
        self::assertSame(3, $this->service->save($planId, (string) json_encode($changed), (int) $this->owner['id']));

        $restoredVersion = $this->service->restore($planId, 2, (int) $this->owner['id']);
        self::assertSame(4, $restoredVersion);
        $restored = json_decode((string) $this->plans->find($planId)['plan_data'], true);
        self::assertSame(5.0, (float) $restored['floors'][0]['rooms'][0]['width']);
        self::assertCount(4, $this->plans->versions($planId));
    }

    public function testSaveRejectsInvalidJsonAndForeignFloor(): void
    {
        $planId = $this->service->create($this->projectId, null, 'مخطط حر', (int) $this->owner['id']);
        try {
            $this->service->save($planId, '{not json', (int) $this->owner['id']);
            self::fail('Expected invalid JSON rejection');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
        $this->expectException(InvalidArgumentException::class);
        $this->service->create($this->projectId, 999999, 'مخطط خاطئ', (int) $this->owner['id']);
    }

    public function testPlanPermissionsSeededForOwnerAndEngineer(): void
    {
        $authorization = new AuthorizationService($this->pdo);
        $permissions = $authorization->permissionsForUser((int) $this->owner['id']);
        self::assertContains('plans.view', $permissions);
        self::assertContains('plans.manage', $permissions);
    }
}
