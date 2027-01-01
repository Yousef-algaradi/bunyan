<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Core\Migrator;
use App\Models\ActivityLog;
use App\Models\Finance;
use App\Models\Project;
use App\Models\User;
use App\Services\AuthService;
use App\Services\CurrencyService;
use App\Services\FinanceService;
use App\Services\ProjectService;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;

final class FinanceImprovementsTest extends TestCase
{
    private PDO $pdo;
    private Finance $finance;
    private FinanceService $service;
    private Project $projects;
    private ProjectService $projectService;
    private array $owner;

    protected function setUp(): void
    {
        Database::reset();
        $config = ['connection' => 'sqlite', 'database' => ':memory:'];
        (new Migrator($config))->migrate();
        $this->pdo = Database::connection($config);
        $users = new User($this->pdo);
        $auth = new AuthService($users, new ActivityLog($this->pdo));
        $auth->createFirstAdmin('Admin', 'admin@example.com', 'strong-password-123', 'strong-password-123');
        $this->owner = $auth->register('Owner', 'owner@example.com', 'strong-password-456', 'strong-password-456');
        $this->projects = new Project($this->pdo);
        $this->finance = new Finance($this->pdo);
        $this->projectService = new ProjectService($this->pdo, $this->projects, $this->finance);
        $this->service = new FinanceService($this->pdo, $this->finance, new CurrencyService($this->pdo));
    }

    protected function tearDown(): void
    {
        Database::reset();
    }

    private function makeProject(): array
    {
        $id = $this->projectService->create($this->owner, [
            'name' => 'فيلا النور', 'description' => '', 'location' => 'صنعاء',
            'land_length' => '20', 'land_width' => '15', 'floors_count' => '2',
            'building_area' => '220', 'start_date' => '2027-01-01', 'expected_end_date' => '2027-12-01',
            'status' => 'building', 'budget_amount' => '0', 'base_currency' => 'YER',
        ]);
        return $this->projects->find($id);
    }

    public function testParseAmountAcceptsThousandsSeparators(): void
    {
        self::assertSame(1200000.0, FinanceService::parseAmount('1,200,000'));
        self::assertSame(1200000.0, FinanceService::parseAmount('1 200 000'));
        self::assertSame(1200.50, FinanceService::parseAmount('1,200.50'));
        self::assertSame(1200000.75, FinanceService::parseAmount(" 1\u{00A0}200\u{00A0}000.75 "));
        self::assertSame(1200.0, FinanceService::parseAmount('١٬٢٠٠'));
        self::assertSame(42.5, FinanceService::parseAmount(42.5));
        self::assertSame(-500.0, FinanceService::parseAmount('-500'));
    }

    public function testParseAmountRejectsCorruptText(): void
    {
        foreach (['abc', '12a', '1.2.3', '', '   ', '1,,200', '1,', ',200', '--5', '1e6', '1,200.5.5', null, true] as $bad) {
            try {
                FinanceService::parseAmount($bad);
                self::fail('Corrupt amount accepted: ' . var_export($bad, true));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testBudgetTemplatesSumToOneHundredOnDefaultStages(): void
    {
        $templates = FinanceService::budgetTemplates();
        self::assertSame(['economy', 'standard', 'premium'], array_keys($templates));
        foreach ($templates as $template) {
            self::assertSame(Finance::DEFAULT_STAGES, array_column($template['items'], 'stage'), $template['key']);
            self::assertEqualsWithDelta(100.0, array_sum(array_column($template['items'], 'percent')), 0.001, $template['key']);
        }
    }

    public function testApplyBudgetTemplateCreatesStageBudgetsSummingToTotal(): void
    {
        $project = $this->makeProject();
        $result = $this->service->applyBudgetTemplate(
            (int) $project['id'],
            'standard',
            '10,000,000',
            'YER',
            (int) $this->owner['id']
        );
        self::assertSame(10000000.0, $result['total']);
        self::assertCount(8, $result['budgets']);
        self::assertEqualsWithDelta(
            10000000.0,
            array_sum(array_column($result['budgets'], 'amount')),
            0.001
        );

        $budgets = $this->finance->budgets((int) $project['id']);
        self::assertCount(8, $budgets);
        self::assertEqualsWithDelta(10000000.0, array_sum(array_map(
            static fn (array $b): float => (float) $b['amount'],
            $budgets
        )), 0.001);

        // Matched to the project's existing stages by name, and the stage
        // budget_amount mirrors its share (الأساسات = 15% of 10,000,000).
        $stages = $this->finance->stages((int) $project['id']);
        self::assertSame('الأساسات', $stages[2]['name']);
        self::assertSame(1500000.0, (float) $stages[2]['budget_amount']);
        $names = array_column($budgets, 'name');
        self::assertContains('ميزانية مرحلة: الأساسات', $names);
        self::assertContains('ميزانية مرحلة: التشطيبات', $names);
    }

    public function testApplyBudgetTemplateRefusesWhenBudgetsAlreadyExist(): void
    {
        $project = $this->makeProject();
        $this->service->applyBudgetTemplate((int) $project['id'], 'economy', 5000000, 'YER', (int) $this->owner['id']);
        try {
            $this->service->applyBudgetTemplate((int) $project['id'], 'premium', 9000000, 'YER', (int) $this->owner['id']);
            self::fail('Second template application was not refused.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('توجد ميزانيات', $e->getMessage());
        }
        self::assertCount(8, $this->finance->budgets((int) $project['id']));

        $other = $this->makeProject();
        $this->finance->createBudget([
            'project_id' => (int) $other['id'], 'name' => 'يدوية', 'amount' => 1000, 'currency' => 'YER',
            'exchange_rate_id' => null, 'exchange_rate_snapshot' => 1.0, 'converted_amount' => 1000,
            'base_currency' => 'YER', 'notes' => null, 'created_by' => (int) $this->owner['id'],
        ]);
        $this->expectException(InvalidArgumentException::class);
        $this->service->applyBudgetTemplate((int) $other['id'], 'standard', 100000, 'YER');
    }

    public function testApplyBudgetTemplateValidatesInput(): void
    {
        $project = $this->makeProject();
        foreach ([['unknown', 1000], ['standard', 0], ['standard', 'ليس رقماً']] as [$key, $total]) {
            try {
                $this->service->applyBudgetTemplate((int) $project['id'], $key, $total, 'YER');
                self::fail("Invalid template input accepted: {$key}");
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        self::assertSame([], $this->finance->budgets((int) $project['id']));
    }

    public function testStageEffectiveStatus(): void
    {
        $today = '2027-06-15';
        self::assertSame('delayed', FinanceService::stageEffectiveStatus(
            ['status' => 'in_progress', 'progress_percent' => 40, 'end_date' => '2027-06-01'],
            $today
        ));
        self::assertSame('delayed', FinanceService::stageEffectiveStatus(
            ['status' => 'not_started', 'progress_percent' => 0, 'end_date' => '2027-06-14'],
            $today
        ));
        // Completed stages are never delayed, even past their end date.
        self::assertSame('completed', FinanceService::stageEffectiveStatus(
            ['status' => 'completed', 'progress_percent' => 100, 'end_date' => '2027-06-01'],
            $today
        ));
        self::assertSame('completed', FinanceService::stageEffectiveStatus(
            ['status' => 'in_progress', 'progress_percent' => 100, 'end_date' => '2027-12-01'],
            $today
        ));
        self::assertSame('in_progress', FinanceService::stageEffectiveStatus(
            ['status' => 'not_started', 'progress_percent' => 25, 'end_date' => '2027-12-01'],
            $today
        ));
        // Ending today is not yet delayed; stored status otherwise wins.
        self::assertSame('not_started', FinanceService::stageEffectiveStatus(
            ['status' => 'not_started', 'progress_percent' => 0, 'end_date' => $today],
            $today
        ));
        self::assertSame('on_hold', FinanceService::stageEffectiveStatus(
            ['status' => 'on_hold', 'progress_percent' => 0, 'end_date' => '2027-12-01'],
            $today
        ));
    }

    public function testPurchaseAcceptsCommaFormattedNumbers(): void
    {
        $project = $this->makeProject();
        $this->service->createPurchaseWithExpense($project, [
            'title' => 'أسمنت', 'material_id' => null, 'supplier_id' => null,
            'stage_id' => null, 'budget_id' => null,
            'quantity' => '1,000', 'unit_price' => '2,500',
            'currency' => 'YER', 'purchase_date' => '2027-02-01', 'notes' => '',
        ], (int) $this->owner['id']);
        $purchase = $this->finance->purchases((int) $project['id'])[0];
        self::assertSame(2500000.0, (float) $purchase['total_amount']);
    }
}
