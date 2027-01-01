<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Core\Migrator;
use App\Models\ActivityLog;
use App\Models\Boq;
use App\Models\Finance;
use App\Models\FloorPlan;
use App\Models\Material;
use App\Models\Project;
use App\Models\User;
use App\Services\AreaCalculator;
use App\Services\AuthService;
use App\Services\AuthorizationService;
use App\Services\BlockCalculator;
use App\Services\BoqService;
use App\Services\ConcreteEstimator;
use App\Services\CostCalculator;
use App\Services\CurrencyService;
use App\Services\MaterialEstimator;
use App\Services\PlanCalculationService;
use App\Services\PlanService;
use App\Services\ProjectService;
use App\Services\VolumeCalculator;
use App\Services\WallCalculator;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;

final class Phase4CalculationsTest extends TestCase
{
    private PDO $pdo;
    private array $owner;
    private int $projectId;
    private int $planId;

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
            'name' => 'بيت الحسابات', 'land_length' => '20', 'land_width' => '15',
            'floors_count' => '1', 'base_currency' => 'YER', 'budget_amount' => '1000000',
        ]);
        $plans = new PlanService(new FloorPlan($this->pdo));
        $this->planId = $plans->create($this->projectId, null, 'مخطط الأرضي', (int) $this->owner['id']);
        $plans->save($this->planId, (string) json_encode($this->validPlan()), (int) $this->owner['id']);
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

    public function testAreaVolumeAndWallCalculators(): void
    {
        self::assertSame(20.0, AreaCalculator::rectangle(5, 4));
        self::assertSame(32.0, AreaCalculator::wallGross(10, 3.2));
        self::assertSame(3.69, AreaCalculator::openings($this->validPlan()['floors'][0]['walls'][0]['openings']));
        self::assertSame(28.31, AreaCalculator::wallNet(10, 3.2, $this->validPlan()['floors'][0]['walls'][0]['openings']));
        self::assertSame(6.0, VolumeCalculator::box(2, 1.5, 2));
        self::assertSame(5.662, VolumeCalculator::wall(28.31, 0.2));
        $wall = WallCalculator::summarize($this->validPlan()['floors'][0]['walls'][0]);
        self::assertSame(10.0, $wall['length']);
        self::assertSame(28.31, $wall['net_area']);
        self::assertSame(5.662, $wall['volume']);
        $this->expectException(InvalidArgumentException::class);
        AreaCalculator::rectangle(-1, 4);
    }

    public function testBlockCalculatorWithOpeningsWasteAndMissingInputs(): void
    {
        // Net 28.31 m², block 0.4x0.2, joint 0.01 => face 0.41*0.21=0.0861
        // 28.31/0.0861 = 328.8 -> 329; +10% waste -> 362 (ceil of 361.7)
        $result = BlockCalculator::estimate(28.31, 0.4, 0.2, 0.01, 10);
        self::assertTrue($result['complete']);
        self::assertSame(362, $result['count']);
        $missing = BlockCalculator::estimate(28.31, null, 0.2, null);
        self::assertFalse($missing['complete']);
        self::assertNull($missing['count']);
        self::assertCount(2, $missing['missing']);
    }

    public function testConcreteAndMaterialEstimatorsRequireUserInputs(): void
    {
        $concrete = ConcreteEstimator::estimate([
            ['name' => 'قاعدة', 'length' => 1.5, 'width' => 1.5, 'height' => 0.5, 'count' => 4],
            ['name' => 'عمود', 'length' => 0.3, 'width' => 0.3, 'height' => 3.2, 'count' => 4],
        ], 5);
        self::assertTrue($concrete['complete']);
        self::assertSame(5.652, $concrete['net_volume']); // 4.5 + 1.152
        self::assertSame(5.935, $concrete['total_volume']);
        $incomplete = ConcreteEstimator::estimate([['name' => 'قاعدة', 'length' => 1.5, 'width' => null, 'height' => 0.5, 'count' => 1]]);
        self::assertFalse($incomplete['complete']);
        self::assertNull($incomplete['total_volume']);

        $material = MaterialEstimator::estimate(50.0, 12.5, 10, 'كجم');
        self::assertTrue($material['complete']);
        self::assertSame(687.5, $material['quantity']);
        $noCoefficient = MaterialEstimator::estimate(50.0, null);
        self::assertFalse($noCoefficient['complete']);
        self::assertNull($noCoefficient['quantity']);
    }

    public function testPlanCalculationTotalsAndIncompleteNotes(): void
    {
        $service = new PlanCalculationService();
        $results = $service->calculate($this->validPlan(), []);
        self::assertSame(20.0, $results['totals']['rooms_area']);
        self::assertSame(57.6, $results['totals']['gross_wall_area']); // 32 + 25.6
        self::assertSame(53.91, $results['totals']['net_wall_area']); // 28.31 + 25.6
        self::assertSame(10.782, $results['totals']['wall_volume']);
        self::assertFalse($results['blocks']['complete']);
        self::assertNotSame([], $results['incomplete']);
        self::assertStringContainsString('مهندس مدني مختص', $results['disclaimer']);

        $full = $service->calculate($this->validPlan(), [
            'block' => ['length' => '0.4', 'height' => '0.2', 'joint' => '0.01', 'waste_percent' => '5'],
            'materials' => [['name' => 'مونة', 'basis' => 'net_wall_area', 'coefficient' => '10', 'unit' => 'كجم', 'waste_percent' => '0', 'notes' => 'معامل المستخدم']],
        ]);
        self::assertTrue($full['blocks']['complete']);
        self::assertSame(539.1, $full['materials'][0]['quantity']); // 53.91*10
    }

    public function testCostCalculatorNeverSumsMixedCurrenciesRaw(): void
    {
        $items = [
            ['category' => 'materials', 'currency' => 'YER', 'total_amount' => 1000, 'converted_amount' => 1000, 'stage_name' => 'الجدران'],
            ['category' => 'labor', 'currency' => 'SAR', 'total_amount' => 100, 'converted_amount' => 14000, 'stage_name' => 'الجدران'],
            ['category' => 'transport', 'currency' => 'USD', 'total_amount' => 50, 'converted_amount' => null, 'stage_name' => null],
            ['category' => 'materials', 'currency' => 'YER', 'total_amount' => null, 'converted_amount' => null, 'stage_name' => null],
        ];
        $summary = CostCalculator::summarize($items, 'YER', 20000);
        self::assertSame(15000.0, $summary['total_converted']);
        self::assertSame(2, $summary['incomplete_count']);
        self::assertFalse($summary['complete']);
        self::assertSame(5000.0, $summary['budget_difference']);
        self::assertSame(100.0, $summary['by_currency']['SAR']);
        self::assertSame(15000.0, $summary['by_stage']['الجدران']);
    }

    public function testBoqGenerationPricingConversionAndManualProtection(): void
    {
        $materials = new Material($this->pdo);
        $blockMaterial = $materials->createMaterial(null, 'بلوك 20', 'حبة', null);
        $materials->addPrice($blockMaterial, null, 500, 'YER', date('Y-m-d'), null, (int) $this->owner['id']);
        $currency = new CurrencyService($this->pdo);
        $currency->createRate('SAR', 'YER', 140, date('Y-m-d'), null, (int) $this->owner['id']);

        $project = (new Project($this->pdo))->find($this->projectId);
        $plan = (new FloorPlan($this->pdo))->find($this->planId);
        $results = (new PlanCalculationService())->calculate($this->validPlan(), [
            'block' => ['length' => 0.4, 'height' => 0.2, 'joint' => 0.01, 'waste_percent' => 0, 'material_id' => $blockMaterial],
        ]);
        $boq = new Boq($this->pdo);
        $runId = $boq->createRun($this->projectId, $this->planId, (int) $plan['current_version'], $results['assumptions'], $results, (int) $this->owner['id']);
        $service = new BoqService($this->pdo, $boq, $currency);
        $generated = $service->generate($project, $plan, $runId, $results, (int) $this->owner['id']);
        self::assertSame(1, $generated['created']);
        $items = $boq->items($this->projectId);
        self::assertCount(1, $items);
        self::assertSame('generated', $items[0]['source']);
        self::assertSame(500.0, (float) $items[0]['unit_price']);
        self::assertSame((float) $items[0]['quantity'] * 500, (float) $items[0]['total_amount']);
        self::assertSame((float) $items[0]['total_amount'], (float) $items[0]['converted_amount']);

        // Manual labor line in SAR converts with the stored snapshot.
        $laborId = $service->saveManual($project, [
            'name' => 'عمالة جدران', 'category' => 'labor', 'unit' => 'يوم',
            'quantity' => '10', 'unit_price' => '100', 'currency' => 'SAR',
            'calculation_method' => 'إدخال يدوي موثق', 'assumptions' => 'اتفاق مقاول',
        ], (int) $this->owner['id']);
        $labor = $boq->findItem($laborId);
        self::assertSame(1000.0, (float) $labor['total_amount']);
        self::assertSame(140000.0, (float) $labor['converted_amount']);
        self::assertSame(140.0, (float) $labor['exchange_rate_snapshot']);

        // Editing the generated line marks it modified; regeneration preserves it.
        $generatedItem = $items[0];
        $service->saveManual($project, [
            'name' => 'بلوك جدران (سعر متفق عليه)', 'category' => 'materials', 'unit' => 'حبة',
            'quantity' => (string) $generatedItem['quantity'], 'unit_price' => '450', 'currency' => 'YER',
            'calculation_method' => 'تعديل يدوي موثق', 'assumptions' => 'عرض مورد',
        ], (int) $this->owner['id'], $generatedItem);
        $service->generate($project, $plan, $runId, $results, (int) $this->owner['id']);
        $after = $boq->items($this->projectId);
        $names = array_map(static fn (array $i): string => (string) $i['name'], $after);
        self::assertContains('بلوك جدران (سعر متفق عليه)', $names);
        self::assertContains('عمالة جدران', $names);
        $modified = array_values(array_filter($after, static fn (array $i): bool => (int) $i['is_modified'] === 1));
        self::assertCount(1, $modified);
        self::assertSame(450.0, (float) $modified[0]['unit_price']);
    }

    public function testBoqMissingExchangeRateStaysIncomplete(): void
    {
        $project = (new Project($this->pdo))->find($this->projectId);
        $service = new BoqService($this->pdo, new Boq($this->pdo), new CurrencyService($this->pdo));
        $id = $service->saveManual($project, [
            'name' => 'نقل بالدولار', 'category' => 'transport', 'unit' => 'رحلة',
            'quantity' => '2', 'unit_price' => '50', 'currency' => 'USD',
        ], (int) $this->owner['id']);
        $item = (new Boq($this->pdo))->findItem($id);
        self::assertSame(100.0, (float) $item['total_amount']);
        self::assertNull($item['converted_amount']);
        self::assertNull($item['exchange_rate_snapshot']);
    }

    public function testCalculationPermissionsSeeded(): void
    {
        $permissions = (new AuthorizationService($this->pdo))->permissionsForUser((int) $this->owner['id']);
        self::assertContains('calculations.view', $permissions);
        self::assertContains('calculations.manage', $permissions);
    }
}
