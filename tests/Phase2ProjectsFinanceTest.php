<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Core\Migrator;
use App\Models\Finance;
use App\Models\Material;
use App\Models\Project;
use App\Models\ProjectStructure;
use App\Models\User;
use App\Services\AreaService;
use App\Services\AdminUserService;
use App\Services\AuthService;
use App\Services\AuthorizationService;
use App\Services\CurrencyService;
use App\Services\DashboardService;
use App\Services\FinanceService;
use App\Services\MissingExchangeRateException;
use App\Services\ProjectService;
use InvalidArgumentException;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class Phase2ProjectsFinanceTest extends TestCase
{
    private PDO $pdo;
    private User $users;
    private AuthService $auth;
    private AuthorizationService $authorization;
    private Project $projects;
    private ProjectService $projectService;
    private ProjectStructure $structure;
    private Material $materials;
    private Finance $finance;
    private CurrencyService $currency;
    private FinanceService $financeService;
    private array $admin;
    private array $owner;
    private array $engineer;
    private array $outsider;

    protected function setUp(): void
    {
        Database::reset();
        $config = ['connection' => 'sqlite', 'database' => ':memory:'];
        (new Migrator($config))->migrate();
        $this->pdo = Database::connection($config);
        $this->users = new User($this->pdo);
        $this->auth = new AuthService($this->users, new \App\Models\ActivityLog($this->pdo));
        $this->authorization = new AuthorizationService($this->pdo);
        $this->projects = new Project($this->pdo);
        $this->finance = new Finance($this->pdo);
        $this->projectService = new ProjectService($this->pdo, $this->projects, $this->finance);
        $this->structure = new ProjectStructure($this->pdo);
        $this->materials = new Material($this->pdo);
        $this->currency = new CurrencyService($this->pdo);
        $this->financeService = new FinanceService($this->pdo, $this->finance, $this->currency);

        $this->admin = $this->auth->createFirstAdmin('Admin', 'admin@example.com', 'strong-password-123', 'strong-password-123');
        $this->owner = $this->auth->register('Owner', 'owner@example.com', 'strong-password-456', 'strong-password-456');
        $this->engineer = $this->auth->register('Engineer', 'eng@example.com', 'strong-password-789', 'strong-password-789');
        (new AdminUserService($this->users))->changeRole((int) $this->admin['id'], (int) $this->engineer['id'], 'engineer');
        $this->engineer = $this->users->findById((int) $this->engineer['id']);
        $this->outsider = $this->auth->register('Outsider', 'out@example.com', 'strong-password-000', 'strong-password-000');
    }

    protected function tearDown(): void
    {
        Database::reset();
    }

    private function makeProject(array $overrides = []): array
    {
        $id = $this->projectService->create($this->owner, array_merge([
            'name' => 'فيلا النور', 'description' => 'بيت عائلي', 'location' => 'صنعاء',
            'land_length' => '20', 'land_width' => '15', 'floors_count' => '2',
            'building_area' => '220', 'start_date' => '2027-01-01', 'expected_end_date' => '2027-12-01',
            'status' => 'building', 'budget_amount' => '0', 'base_currency' => 'YER',
            'assigned_engineer_id' => (string) $this->engineer['id'],
        ], $overrides));
        return $this->projects->find($id);
    }

    public function testPhase2PermissionsSeededByRole(): void
    {
        foreach (['materials.view', 'materials.manage', 'finance.view', 'finance.manage', 'exchange_rates.manage'] as $permission) {
            self::assertTrue($this->authorization->userCan((int) $this->admin['id'], $permission), $permission);
            self::assertTrue($this->authorization->userCan((int) $this->owner['id'], $permission), $permission);
        }
        self::assertTrue($this->authorization->userCan((int) $this->engineer['id'], 'materials.view'));
        self::assertTrue($this->authorization->userCan((int) $this->engineer['id'], 'finance.view'));
        self::assertFalse($this->authorization->userCan((int) $this->engineer['id'], 'materials.manage'));
        self::assertFalse($this->authorization->userCan((int) $this->engineer['id'], 'finance.manage'));
        self::assertFalse($this->authorization->userCan((int) $this->engineer['id'], 'exchange_rates.manage'));
    }

    public function testProjectCreateDerivesLandAreaAndDefaultStages(): void
    {
        $project = $this->makeProject();
        self::assertSame(300.0, (float) $project['land_area']); // 20 x 15 derived
        self::assertSame((int) $this->owner['id'], (int) $project['user_id']);
        self::assertSame((int) $this->engineer['id'], (int) $project['assigned_engineer_id']);
        $stages = $this->finance->stages((int) $project['id']);
        self::assertCount(8, $stages);
        self::assertSame('تجهيز الموقع', $stages[0]['name']);
        self::assertSame('التشطيبات', $stages[7]['name']);
        self::assertSame('YER', $stages[0]['currency']);
    }

    public function testProjectVisibilityOwnerAssignedEngineerAdminOutsider(): void
    {
        $project = $this->makeProject();
        self::assertTrue($this->projects->canAccess($this->owner, $project));
        self::assertTrue($this->projects->canAccess($this->engineer, $project));
        self::assertTrue($this->projects->canAccess($this->admin, $project));
        self::assertFalse($this->projects->canAccess($this->outsider, $project));
        // Assigned engineer can work on the project but not delete/archive/reassign it.
        self::assertTrue($this->projects->canManage($this->owner, $project));
        self::assertFalse($this->projects->canManage($this->engineer, $project));
        self::assertCount(1, $this->projects->listAccessible($this->engineer, '', ''));
        self::assertCount(0, $this->projects->listAccessible($this->outsider, '', ''));
        self::assertCount(1, $this->projects->listAccessible($this->admin, 'النور', 'building'));
        self::assertCount(0, $this->projects->listAccessible($this->admin, '', 'completed'));
    }

    public function testProjectValidationAndArchiveAndControlledDelete(): void
    {
        try {
            $this->projectService->create($this->owner, ['name' => 'x', 'base_currency' => 'EUR']);
            self::fail('Invalid project accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, $this->projects->countForUser((int) $this->owner['id'], false));
        }

        $project = $this->makeProject();
        $this->projects->archive((int) $project['id']);
        self::assertSame('archived', $this->projects->find((int) $project['id'])['status']);

        try {
            $this->projectService->delete($project, false);
            self::fail('Delete without confirmation accepted.');
        } catch (InvalidArgumentException) {
            self::assertNotNull($this->projects->find((int) $project['id']));
        }

        $this->structure->createBuilding((int) $project['id'], 'المبنى الرئيسي', '');
        try {
            $this->projectService->delete($this->projects->find((int) $project['id']), true);
            self::fail('Delete with related building accepted.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('استخدم الأرشفة بدلاً من الحذف', $e->getMessage());
        }

        $empty = $this->makeProject(['name' => 'مشروع فارغ']);
        $this->projectService->delete($empty, true);
        self::assertNull($this->projects->find((int) $empty['id']));
        self::assertCount(0, $this->finance->stages((int) $empty['id']));
    }

    public function testStructureCrudRoomAreaDerivedAndDuplicateFloorRejected(): void
    {
        $project = $this->makeProject();
        $buildingId = $this->structure->createBuilding((int) $project['id'], 'المبنى الرئيسي', '');
        $floorId = $this->structure->createFloor($buildingId, 'الدور الأرضي', 0, 3.2, 180.0);
        try {
            $this->structure->createFloor($buildingId, 'مكرر', 0, 3.0, null);
            self::fail('Duplicate floor number accepted.');
        } catch (PDOException) {
            self::assertSame((int) $project['id'], $this->structure->floorProjectId($floorId));
        }

        $roomId = $this->structure->createRoom($floorId, 'مجلس', 6.0, 4.0, 3.2);
        $tree = $this->structure->tree((int) $project['id']);
        self::assertSame(24.0, $tree[0]['floors'][0]['rooms'][0]['area']);
        self::assertSame(24.0, $tree[0]['floors'][0]['rooms_area']);
        // Area is not stored in the rooms table at all.
        $columns = array_column($this->pdo->query('PRAGMA table_info(rooms)')->fetchAll(), 'name');
        self::assertNotContains('area', $columns);

        $this->structure->updateRoom($roomId, 'مجلس كبير', 7.5, 4.0, 3.2);
        $tree = $this->structure->tree((int) $project['id']);
        self::assertSame(30.0, $tree[0]['floors'][0]['rooms'][0]['area']);

        $this->structure->deleteRoom($roomId);
        $this->structure->deleteFloor($floorId);
        $this->structure->deleteBuilding($buildingId);
        self::assertSame([], $this->structure->tree((int) $project['id']));
    }

    public function testAreaService(): void
    {
        self::assertSame(24.0, AreaService::roomArea(6, 4));
        self::assertSame(300.0, AreaService::landAreaFromSides(20, 15));
        self::assertNull(AreaService::landAreaFromSides(20, null));
        $this->expectException(InvalidArgumentException::class);
        AreaService::roomArea(0, 4);
    }

    public function testMaterialsPriceHistoryIsAppendOnly(): void
    {
        $categoryId = $this->materials->createCategory('أسمنت', '');
        $supplierId = $this->materials->createSupplier(['name' => 'مورد النور', 'phone' => '777', 'email' => '', 'address' => 'صنعاء', 'notes' => '']);
        $materialId = $this->materials->createMaterial($categoryId, 'أسمنت بورتلاندي', 'كيس', '');
        $this->materials->addPrice($materialId, $supplierId, 4500, 'YER', '2026-12-01', '', (int) $this->owner['id']);
        $this->materials->addPrice($materialId, $supplierId, 4800, 'YER', '2026-12-20', 'ارتفع السعر', (int) $this->owner['id']);

        $history = $this->materials->priceHistory($materialId);
        self::assertCount(2, $history);
        self::assertSame(4800.0, (float) $history[0]['price']);
        self::assertSame(4500.0, (float) $history[1]['price']); // old price kept
        $list = $this->materials->listMaterials('أسمنت', $categoryId);
        self::assertSame(4800.0, (float) $list[0]['latest_price']);
        self::assertSame(2, $this->materials->supplierUsage($supplierId));

        $this->materials->updateMaterial($materialId, $categoryId, 'أسمنت بورتلاندي 42.5', 'كيس', '', false);
        self::assertSame(0, (int) $this->materials->findMaterial($materialId)['is_active']);
    }

    public function testCurrencyConversionDirectInverseLatestAndMissing(): void
    {
        $same = $this->currency->convert(100, 'YER', 'YER', '2026-12-01');
        self::assertSame(100.0, $same['converted']);
        self::assertSame(1.0, $same['snapshot']);

        $this->currency->createRate('SAR', 'YER', 140, '2026-12-01', '', (int) $this->owner['id']);
        $this->currency->createRate('SAR', 'YER', 145, '2026-12-20', '', (int) $this->owner['id']);
        $direct = $this->currency->convert(10, 'SAR', 'YER', '2026-12-10');
        self::assertSame(1400.0, $direct['converted']); // latest rate on/before date
        $later = $this->currency->convert(10, 'SAR', 'YER', '2026-12-25');
        self::assertSame(1450.0, $later['converted']);
        $inverse = $this->currency->convert(1400, 'YER', 'SAR', '2026-12-10');
        self::assertSame(10.0, $inverse['converted']);
        self::assertSame('inverse', $inverse['source']);

        try {
            $this->currency->convert(100, 'USD', 'YER', '2026-12-10');
            self::fail('Missing rate did not throw.');
        } catch (MissingExchangeRateException $e) {
            self::assertStringContainsString('لن يتم اختراع سعر', $e->getMessage());
        }
    }

    public function testFinanceSnapshotsSummaryAndHistoricalStability(): void
    {
        $project = $this->makeProject();
        $stages = $this->finance->stages((int) $project['id']);
        $this->currency->createRate('SAR', 'YER', 140, '2026-12-01', '', (int) $this->owner['id']);

        $budgetConversion = $this->currency->convert(1000, 'SAR', 'YER', '2026-12-05');
        $budgetId = $this->finance->createBudget([
            'project_id' => (int) $project['id'], 'name' => 'ميزانية الهيكل', 'amount' => 1000, 'currency' => 'SAR',
            'exchange_rate_id' => $budgetConversion['exchange_rate_id'], 'exchange_rate_snapshot' => $budgetConversion['snapshot'],
            'converted_amount' => $budgetConversion['converted'], 'base_currency' => 'YER', 'notes' => '', 'created_by' => (int) $this->owner['id'],
        ]);
        self::assertSame(140000.0, (float) $this->finance->budgets((int) $project['id'])[0]['converted_amount']);

        $expenseConversion = $this->currency->convert(100, 'SAR', 'YER', '2026-12-06');
        $this->finance->createExpense([
            'project_id' => (int) $project['id'], 'stage_id' => (int) $stages[2]['id'], 'budget_id' => $budgetId, 'purchase_id' => null,
            'title' => 'حفر الأساسات', 'category' => 'عمالة', 'amount' => 100, 'currency' => 'SAR', 'expense_date' => '2026-12-06',
            'exchange_rate_id' => $expenseConversion['exchange_rate_id'], 'exchange_rate_snapshot' => $expenseConversion['snapshot'],
            'converted_amount' => $expenseConversion['converted'], 'base_currency' => 'YER', 'notes' => '', 'created_by' => (int) $this->owner['id'],
        ]);

        // Purchase generates linked expense atomically: 50 x 10 SAR = 500 SAR = 70000 YER.
        $purchaseId = $this->financeService->createPurchaseWithExpense($project, [
            'title' => 'أسمنت', 'material_id' => null, 'supplier_id' => null, 'stage_id' => (int) $stages[2]['id'], 'budget_id' => $budgetId,
            'quantity' => 50, 'unit_price' => 10, 'currency' => 'SAR', 'purchase_date' => '2026-12-07', 'notes' => '',
        ], (int) $this->owner['id']);
        $purchase = $this->finance->purchases((int) $project['id'])[0];
        self::assertSame(500.0, (float) $purchase['total_amount']);
        self::assertSame(70000.0, (float) $purchase['converted_amount']);
        $expenses = $this->finance->expenses((int) $project['id']);
        self::assertCount(2, $expenses);
        $linked = array_values(array_filter($expenses, static fn (array $e): bool => (int) ($e['purchase_id'] ?? 0) === $purchaseId));
        self::assertCount(1, $linked);
        self::assertSame(70000.0, (float) $linked[0]['converted_amount']);

        $summary = $this->financeService->summary($project);
        self::assertSame(140000.0, $summary['planned']);
        self::assertSame(84000.0, $summary['actual']); // 14000 + 70000 converted snapshots
        self::assertSame(56000.0, $summary['remaining']);
        self::assertSame(60.0, $summary['spent_percent']);
        // Raw currencies stay separate, never added to YER amounts.
        self::assertSame(1000.0, $summary['by_currency']['SAR']['budgets']);
        self::assertSame(600.0, $summary['by_currency']['SAR']['expenses']);
        self::assertArrayNotHasKey('YER', $summary['by_currency']);
        // Stage actual derived from linked expenses.
        $stageRows = $this->finance->stages((int) $project['id']);
        self::assertSame(84000.0, (float) $stageRows[2]['actual_amount']);

        // A later rate change must not rewrite history.
        $this->currency->createRate('SAR', 'YER', 200, '2026-12-25', '', (int) $this->owner['id']);
        $summaryAfter = $this->financeService->summary($project);
        self::assertSame(140000.0, $summaryAfter['planned']);
        self::assertSame(84000.0, $summaryAfter['actual']);

        // Deleting the purchase removes its linked expense too.
        $this->finance->deletePurchase($purchaseId);
        self::assertCount(1, $this->finance->expenses((int) $project['id']));
    }

    public function testMissingRateBlocksPurchaseWithoutPartialRecords(): void
    {
        $project = $this->makeProject();
        try {
            $this->financeService->createPurchaseWithExpense($project, [
                'title' => 'حديد', 'material_id' => null, 'supplier_id' => null, 'stage_id' => null, 'budget_id' => null,
                'quantity' => 2, 'unit_price' => 500, 'currency' => 'USD', 'purchase_date' => '2026-12-07', 'notes' => '',
            ], (int) $this->owner['id']);
            self::fail('Purchase without exchange rate accepted.');
        } catch (MissingExchangeRateException) {
            self::assertSame([], $this->finance->purchases((int) $project['id']));
            self::assertSame([], $this->finance->expenses((int) $project['id']));
        }
    }

    public function testBaseCurrencyLockedAfterFinanceAndDashboardGroupsByCurrency(): void
    {
        $project = $this->makeProject(['budget_amount' => '500000']);
        $this->finance->createBudget([
            'project_id' => (int) $project['id'], 'name' => 'رئيسية', 'amount' => 500000, 'currency' => 'YER',
            'exchange_rate_id' => null, 'exchange_rate_snapshot' => 1.0, 'converted_amount' => 500000,
            'base_currency' => 'YER', 'notes' => '', 'created_by' => (int) $this->owner['id'],
        ]);
        try {
            $this->projectService->update($project, [
                'name' => $project['name'], 'status' => 'building', 'base_currency' => 'USD', 'floors_count' => '2',
            ]);
            self::fail('Base currency change after finance accepted.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('لا يمكن تغيير العملة الأساسية', $e->getMessage());
        }

        $usd = $this->makeProject(['name' => 'مشروع دولاري', 'base_currency' => 'USD', 'budget_amount' => '10000']);
        $dashboard = new DashboardService($this->pdo, $this->projects, $this->finance, $this->financeService);
        $stats = $dashboard->stats($this->owner);
        self::assertSame(2, $stats['project_count']);
        self::assertSame(500000.0, $stats['by_currency']['YER']['planned']);
        self::assertSame(10000.0, $stats['by_currency']['USD']['planned']); // separate, not summed
        self::assertSame(2, $stats['active_count']);
    }
}
