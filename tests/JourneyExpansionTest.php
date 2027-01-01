<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Core\Migrator;
use App\Models\Journey;
use App\Services\AssistantService;
use App\Services\DesignCatalog;
use App\Services\JourneyService;
use App\Services\PlanGeneratorService;
use App\Services\PlanValidator;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;

final class JourneyExpansionTest extends TestCase
{
    private PDO $pdo;
    private Journey $journey;
    private int $userId;
    private int $projectId;
    /** @var array<string,mixed> */
    private array $project;

    protected function setUp(): void
    {
        Database::reset();
        $config = ['connection' => 'sqlite', 'database' => ':memory:'];
        (new Migrator($config))->migrate();
        $this->pdo = Database::connection($config);
        $this->pdo->exec("INSERT INTO users (name, email, password_hash) VALUES ('Owner', 'owner@example.com', 'x')");
        $this->userId = (int) $this->pdo->lastInsertId();
        $stmt = $this->pdo->prepare(
            "INSERT INTO projects (user_id, name, land_length, land_width, budget_amount, base_currency)
             VALUES (:user_id, 'بيت الرحلة', 18, 15, 5000000, 'YER')"
        );
        $stmt->execute(['user_id' => $this->userId]);
        $this->projectId = (int) $this->pdo->lastInsertId();
        $this->project = $this->pdo->query('SELECT * FROM projects WHERE id = ' . $this->projectId)->fetch();
        $this->journey = new Journey($this->pdo);
    }

    protected function tearDown(): void
    {
        Database::reset();
    }

    public function testNeedsProgressCustomizationUpserts(): void
    {
        self::assertNull($this->journey->needs($this->projectId));
        $this->journey->saveNeeds($this->projectId, ['bedrooms' => 4, 'parking' => 1, 'preferences' => 'مجلس واسع']);
        $needs = $this->journey->needs($this->projectId);
        self::assertSame(4, $needs['bedrooms']);
        self::assertSame(1, $needs['majlis']); // default merged
        self::assertSame(1, $needs['parking']);
        self::assertSame('مجلس واسع', $needs['preferences']);

        // Partial update keeps other fields and stays a single row.
        $this->journey->saveNeeds($this->projectId, ['bathrooms' => 3]);
        $needs = $this->journey->needs($this->projectId);
        self::assertSame(4, $needs['bedrooms']);
        self::assertSame(3, $needs['bathrooms']);
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM project_needs')->fetchColumn());

        $this->journey->saveProgress($this->projectId, 'project_data', 'completed');
        $this->journey->saveProgress($this->projectId, 'plan_suggestions', 'in_progress');
        $progress = $this->journey->progress($this->projectId);
        self::assertSame('completed', $progress['project_data']['status']);
        self::assertNotEmpty($progress['project_data']['completed_at']);
        self::assertNull($progress['plan_suggestions']['completed_at']);
        $this->journey->saveProgress($this->projectId, 'project_data', 'pending');
        self::assertNull($this->journey->progress($this->projectId)['project_data']['completed_at']);

        self::assertNull($this->journey->customization($this->projectId));
        $this->journey->saveCustomization($this->projectId, DesignCatalog::validate(['palette_key' => 'warm_sand']));
        $custom = $this->journey->customization($this->projectId);
        self::assertSame('warm_sand', $custom['palette_key']);
        self::assertSame('#F6EBDD', $custom['interior_wall_color']);
        $this->journey->saveCustomization($this->projectId, ['door_style' => 'glass']);
        $custom = $this->journey->customization($this->projectId);
        self::assertSame('glass', $custom['door_style']);
        self::assertSame('warm_sand', $custom['palette_key']);
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM design_customizations')->fetchColumn());
    }

    public function testAssistantActionsAreRecordedOnce(): void
    {
        $this->journey->recordAssistantAction($this->projectId, $this->userId, 'choose_plan', 'accepted');
        $this->journey->recordAssistantAction($this->projectId, $this->userId, 'choose_plan', 'accepted');
        $this->journey->recordAssistantAction($this->projectId, $this->userId, 'choose_plan', 'dismissed');
        self::assertSame(['choose_plan' => 'dismissed'], $this->journey->assistantActions($this->projectId));
        self::assertSame(2, (int) $this->pdo->query('SELECT COUNT(*) FROM assistant_actions')->fetchColumn());
    }

    public function testGeneratorProducesThreeDistinctDeterministicOptions(): void
    {
        $needs = ['bedrooms' => 3, 'majlis' => 1, 'living_rooms' => 1, 'kitchens' => 1, 'bathrooms' => 2, 'parking' => 1];
        $generator = new PlanGeneratorService();
        $options = $generator->generate($this->project, $needs);
        self::assertCount(3, $options);
        self::assertSame(['traditional', 'open', 'family'], array_column($options, 'key'));
        self::assertSame($options, $generator->generate($this->project, $needs), 'same inputs must give same outputs');

        // Land 18x15 minus 1.5 m setback per side => building 15x12.
        $layouts = [];
        foreach ($options as $option) {
            self::assertSame(180.0, $option['total_area']);
            self::assertNotEmpty($option['features']);
            self::assertNotEmpty($option['notes']);
            $plan = $option['plan'];
            self::assertSame(2, $plan['schema_version']);
            $floor = $plan['floors'][0];
            self::assertNotEmpty($floor['walls']);
            self::assertNotEmpty($floor['furniture']);
            $layouts[] = json_encode(array_map(
                static fn (array $r): array => [$r['name'], $r['x'], $r['y'], $r['width'], $r['depth']],
                $floor['rooms']
            ));
            // Rooms inside the building outline, summary areas exact, no overlaps.
            self::assertCount(count($floor['rooms']), $option['rooms_summary']);
            foreach ($floor['rooms'] as $i => $room) {
                self::assertGreaterThanOrEqual(0.0, $room['x']);
                self::assertGreaterThanOrEqual(0.0, $room['y']);
                self::assertLessThanOrEqual(15.001, $room['x'] + $room['width']);
                self::assertLessThanOrEqual(12.001, $room['y'] + $room['depth']);
                self::assertEqualsWithDelta(
                    $room['width'] * $room['depth'],
                    $option['rooms_summary'][$i]['area'],
                    0.02
                );
                foreach ($floor['rooms'] as $j => $other) {
                    if ($j <= $i) {
                        continue;
                    }
                    $overlapX = min($room['x'] + $room['width'], $other['x'] + $other['width']) - max($room['x'], $other['x']);
                    $overlapY = min($room['y'] + $room['depth'], $other['y'] + $other['depth']) - max($room['y'], $other['y']);
                    self::assertTrue($overlapX <= 0.01 || $overlapY <= 0.01, 'rooms must not overlap');
                }
            }
            $bedrooms = array_filter($option['rooms_summary'], static fn (array $r): bool => str_contains($r['name'], 'نوم'));
            self::assertCount(3, $bedrooms);
            foreach ($floor['furniture'] as $item) {
                self::assertContains($item['type'], ['sofa', 'bed', 'table', 'wardrobe', 'kitchen_counter', 'bathroom_fixture']);
                self::assertArrayHasKey('locked', $item);
                self::assertArrayHasKey('label', $item);
            }
            // Current validator is v1: simulate the coordinator's v2 extension
            // by validating the same document as v1 without furniture.
            $v1 = $plan;
            $v1['schema_version'] = 1;
            unset($v1['floors'][0]['furniture']);
            $validated = (new PlanValidator())->validate($v1);
            self::assertCount(count($floor['walls']), $validated['floors'][0]['walls']);
            self::assertCount(count($floor['rooms']), $validated['floors'][0]['rooms']);
        }
        self::assertCount(3, array_unique($layouts), 'the three layouts must actually differ');
    }

    public function testGeneratorDeclaresDefaultsAndShrinksForSmallLand(): void
    {
        $generator = new PlanGeneratorService();
        $noLand = $generator->generate(['id' => 1], ['bedrooms' => 3]);
        self::assertSame(120.0, $noLand[0]['total_area']); // declared 12x10 default
        self::assertStringContainsString('افتراض صريح 12 × 10', implode(' ', $noLand[0]['notes']));

        $small = $generator->generate(
            ['id' => 1, 'land_length' => 9, 'land_width' => 8],
            ['bedrooms' => 5, 'majlis' => 1, 'living_rooms' => 1, 'kitchens' => 1, 'bathrooms' => 3]
        );
        $notes = implode(' ', $small[0]['notes']);
        self::assertStringContainsString('قُلّص', $notes);
        foreach ($small as $option) {
            foreach ($option['plan']['floors'][0]['rooms'] as $room) {
                self::assertGreaterThanOrEqual(0.5, $room['width']);
                self::assertGreaterThanOrEqual(0.5, $room['depth']);
                self::assertLessThanOrEqual($option['building_length'] + 0.001, $room['x'] + $room['width']);
                self::assertLessThanOrEqual($option['building_width'] + 0.001, $room['y'] + $room['depth']);
            }
        }
    }

    public function testJourneyEvaluationBeforeAndAfterRealData(): void
    {
        $service = new JourneyService($this->pdo);
        $before = $service->stagesFor($this->project);
        self::assertCount(8, $before['stages']);
        self::assertSame(0, $before['percent']);
        self::assertSame('project_data', $before['current_key']);
        foreach ($before['stages'] as $stage) {
            self::assertFalse($stage['complete'], $stage['key']);
            self::assertNotSame('', $stage['link']);
            self::assertNotEmpty($stage['requirements']);
        }

        $this->journey->saveNeeds($this->projectId, ['bedrooms' => 3]);
        $option = (new PlanGeneratorService())->generate($this->project, $this->journey->needs($this->projectId))[0];
        $stmt = $this->pdo->prepare(
            'INSERT INTO floor_plans (project_id, name, schema_version, current_version, plan_data, created_by)
             VALUES (:project_id, :name, 2, 1, :plan_data, :created_by)'
        );
        $stmt->execute([
            'project_id' => $this->projectId, 'name' => $option['title'],
            'plan_data' => json_encode($option['plan'], JSON_UNESCAPED_UNICODE),
            'created_by' => $this->userId,
        ]);
        $planId = (int) $this->pdo->lastInsertId();
        $this->journey->saveCustomization($this->projectId, DesignCatalog::validate([]));
        $this->pdo->prepare(
            "INSERT INTO calculation_runs (project_id, plan_id, assumptions, results, created_by)
             VALUES (:project_id, :plan_id, '{}', '{}', :created_by)"
        )->execute(['project_id' => $this->projectId, 'plan_id' => $planId, 'created_by' => $this->userId]);
        $this->pdo->prepare(
            "INSERT INTO budgets (project_id, name, amount, currency, base_currency, created_by)
             VALUES (:project_id, 'الميزانية الرئيسية', 5000000, 'YER', 'YER', :created_by)"
        )->execute(['project_id' => $this->projectId, 'created_by' => $this->userId]);

        $after = $service->syncProgress($this->projectId);
        $complete = [];
        foreach ($after['stages'] as $stage) {
            $complete[$stage['key']] = $stage['complete'];
        }
        self::assertTrue($complete['project_data']);
        self::assertTrue($complete['plan_suggestions']);
        self::assertTrue($complete['customize']);
        self::assertTrue($complete['view_3d']);
        self::assertTrue($complete['quantities']);
        self::assertTrue($complete['budget']);
        self::assertFalse($complete['construction']);
        self::assertTrue($complete['report_tour']);
        self::assertSame(88, $after['percent']); // 7 of 8
        self::assertSame('construction', $after['current_key']);
        self::assertSame($planId, $after['plan_id']);
        self::assertStringContainsString('id=' . $planId, JourneyService::link('view_3d', $this->projectId, $planId));

        $progress = $this->journey->progress($this->projectId);
        self::assertCount(8, $progress);
        self::assertSame('completed', $progress['report_tour']['status']);
        self::assertSame('in_progress', $progress['construction']['status']);
    }

    public function testAssistantUsesOnlyRecordedPrices(): void
    {
        $assistant = new AssistantService();
        $stages = (new JourneyService($this->pdo))->stagesFor($this->project)['stages'];

        $withoutMaterials = $assistant->suggestions($this->project, null, $stages);
        $keys = array_column($withoutMaterials, 'key');
        self::assertContains('missing_needs', $keys);
        self::assertNotContains('cheapest_material', $keys);
        foreach ($withoutMaterials as $suggestion) {
            self::assertArrayHasKey('action_link', $suggestion);
            self::assertDoesNotMatchRegularExpression('/سعر|بسعر/', $suggestion['body']);
        }

        $withMaterials = $assistant->suggestions($this->project, ['bedrooms' => 3], $stages, [
            'materials' => [
                ['name' => 'بلوك 20 سم', 'price' => 500, 'currency' => 'YER'],
                ['name' => 'بلوك 15 سم', 'price' => 300, 'currency' => 'YER'],
            ],
            'budget_remaining' => 1000,
            'rooms' => [['name' => 'غرفة نوم 3', 'width' => 2.0, 'depth' => 2.4, 'area' => 4.8]],
        ]);
        $byKey = [];
        foreach ($withMaterials as $suggestion) {
            $byKey[$suggestion['key']] = $suggestion;
        }
        self::assertArrayHasKey('cheapest_material', $byKey);
        self::assertStringContainsString('بلوك 15 سم', $byKey['cheapest_material']['body']);
        self::assertStringContainsString('300 YER', $byKey['cheapest_material']['body']);
        self::assertStringNotContainsString('500', $byKey['cheapest_material']['body']);
        self::assertArrayHasKey('small_room_1', $byKey);

        $overrun = $assistant->suggestions($this->project, ['bedrooms' => 3], $stages, [
            'budget_total' => 1000, 'expenses_total' => 1400, 'delayed_stages' => ['الأساسات'],
        ]);
        $keys = array_column($overrun, 'key');
        self::assertContains('budget_overrun', $keys);
        self::assertContains('stage_delay', $keys);
    }

    public function testDesignCatalogPalettesOptionsAndValidation(): void
    {
        $palettes = DesignCatalog::palettes();
        self::assertCount(4, $palettes);
        self::assertSame(['bunyan', 'warm_sand', 'olive_stone', 'coastal_light'], array_column($palettes, 'key'));
        $options = DesignCatalog::options();
        foreach (['floor_materials', 'finish_styles', 'furniture_styles', 'door_styles', 'window_styles'] as $group) {
            self::assertNotEmpty($options[$group], $group);
        }

        $clean = DesignCatalog::validate(['palette_key' => 'olive_stone', 'interior_wall_color' => '#abc']);
        self::assertSame('#AABBCC', $clean['interior_wall_color']);
        self::assertSame('stone', $clean['floor_material']); // filled from palette

        try {
            DesignCatalog::validate(['interior_wall_color' => '#GGGGGG']);
            self::fail('Expected invalid color rejection');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
        $this->expectException(InvalidArgumentException::class);
        DesignCatalog::validate(['floor_material' => 'gold']);
    }
}
