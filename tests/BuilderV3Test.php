<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;
use App\Core\Migrator;
use App\Models\MarketCatalog;
use App\Services\FinalPriceService;
use App\Services\JourneyService;
use App\Services\MarketPriceService;
use App\Services\PlanGeneratorService;
use App\Services\PlanValidator;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Builder v3 backend: footprint fix, multi-floor generation, market catalog
 * seed/update quarantine, final price engine, schema v3 validator, links.
 */
final class BuilderV3Test extends TestCase
{
    private PDO $pdo;
    private PlanGeneratorService $generator;
    private PlanValidator $validator;
    private MarketPriceService $market;

    protected function setUp(): void
    {
        Database::reset();
        $config = ['connection' => 'sqlite', 'database' => ':memory:'];
        (new Migrator($config))->migrate();
        $this->pdo = Database::connection($config);
        $this->generator = new PlanGeneratorService();
        $this->validator = new PlanValidator();
        $this->market = new MarketPriceService();
    }

    protected function tearDown(): void
    {
        Database::reset();
    }

    /** @return array<string,mixed> */
    private function needs(): array
    {
        return ['bedrooms' => 3, 'majlis' => 1, 'living_rooms' => 1, 'kitchens' => 1, 'bathrooms' => 2, 'parking' => 0];
    }

    public function testFootprintNeverExceedsRecordedBuildingArea(): void
    {
        // The reported bug: land 20x15 with building_area 120 produced 17x12.
        $project = ['land_length' => 20, 'land_width' => 15, 'building_area' => 120];
        foreach ($this->generator->generate($project, $this->needs()) as $option) {
            self::assertLessThanOrEqual(120.5, $option['total_area'], 'plan must not exceed building_area');
            self::assertLessThanOrEqual(17.0, $option['building_length'], 'inside land minus setback');
            self::assertLessThanOrEqual(12.0, $option['building_width'], 'inside land minus setback');
            // Land aspect ratio preserved (20:15).
            self::assertEqualsWithDelta(20 / 15, $option['building_length'] / $option['building_width'], 0.02);
        }

        // Explicit footprint wins over building_area and land.
        $explicit = ['land_length' => 20, 'land_width' => 15, 'building_area' => 120,
                     'building_length' => 12, 'building_width' => 10];
        $option = $this->generator->generate($explicit, $this->needs())[0];
        self::assertSame(12.0, $option['building_length']);
        self::assertSame(10.0, $option['building_width']);

        // Building area larger than the land allows is capped inside the land.
        $oversized = ['land_length' => 14, 'land_width' => 12, 'building_area' => 400];
        $option = $this->generator->generate($oversized, $this->needs())[0];
        self::assertLessThanOrEqual(11.0, $option['building_length']);
        self::assertLessThanOrEqual(9.0, $option['building_width']);
    }

    public function testBuilderPlanMultiFloorInsideFootprintAndValid(): void
    {
        $project = ['land_length' => 20, 'land_width' => 15, 'building_area' => 120];
        $plan = $this->generator->generateBuilderPlan($project, $this->needs(), 2);
        $validated = $this->validator->validate($plan);

        self::assertSame(3, $validated['schema_version']);
        self::assertCount(2, $validated['floors']);

        // Footprint from building_area at land ratio.
        $footprintW = sqrt(120 * 20 / 15);
        $footprintD = 120 / $footprintW;
        $stairRects = [];
        foreach ($validated['floors'] as $floor) {
            self::assertNotEmpty($floor['walls']);
            self::assertNotEmpty($floor['furniture']);
            $types = array_column($floor['rooms'], 'type');
            foreach ($floor['rooms'] as $room) {
                self::assertContains($room['type'], PlanValidator::ROOM_TYPES);
                self::assertGreaterThanOrEqual(-0.001, $room['x']);
                self::assertGreaterThanOrEqual(-0.001, $room['y']);
                self::assertLessThanOrEqual($footprintW + 0.01, $room['x'] + $room['width'], 'room inside footprint');
                self::assertLessThanOrEqual($footprintD + 0.01, $room['y'] + $room['depth'], 'room inside footprint');
                if ($room['type'] === 'stair') {
                    $stairRects[] = [$room['x'], $room['y'], $room['width'], $room['depth']];
                }
            }
            self::assertContains('stair', $types, 'every floor has the stair');
            // Furniture carries catalog_key + room_id referencing real rooms.
            $roomIds = array_column($floor['rooms'], 'id');
            $priced = 0;
            foreach ($floor['furniture'] as $item) {
                self::assertArrayHasKey('room_id', $item);
                self::assertContains($item['room_id'], $roomIds);
                if (isset($item['catalog_key'])) {
                    $priced++;
                }
            }
            self::assertGreaterThan(0, $priced);
        }
        // Stair fixed in the same place on both floors.
        self::assertCount(2, $stairRects);
        self::assertSame($stairRects[0], $stairRects[1]);

        $groundTypes = array_column($validated['floors'][0]['rooms'], 'type');
        foreach (['majlis', 'living', 'kitchen', 'bathroom', 'bedroom'] as $type) {
            self::assertContains($type, $groundTypes, 'ground floor has ' . $type);
        }
        $upperTypes = array_column($validated['floors'][1]['rooms'], 'type');
        foreach (['living', 'bedroom', 'children', 'bathroom'] as $type) {
            self::assertContains($type, $upperTypes, 'upper floor has ' . $type);
        }

        // Deterministic, and single-floor mode has no stair strip.
        self::assertSame($plan, $this->generator->generateBuilderPlan($project, $this->needs(), 2));
        $single = $this->validator->validate($this->generator->generateBuilderPlan($project, $this->needs(), 1));
        self::assertCount(1, $single['floors']);
        self::assertNotContains('stair', array_column($single['floors'][0]['rooms'], 'type'));
    }

    public function testMarketCatalogSeedIsDocumentedAndIdempotent(): void
    {
        $inserted = $this->market->ensureSeeded($this->pdo);
        self::assertGreaterThanOrEqual(15, $inserted);
        self::assertSame(0, $this->market->ensureSeeded($this->pdo), 'seeding twice inserts nothing');

        $catalog = $this->market->catalog($this->pdo);
        self::assertSame(4150.0, $catalog['cement_bag']['price']);
        self::assertSame('2026-12-15', $catalog['cement_bag']['price_date']);
        self::assertSame(406000.0, $catalog['steel_ton']['price']);
        self::assertSame(300.0, $catalog['block_piece']['price']);
        self::assertSame(135000.0, $catalog['finishing_medium_m2']['price']);
        self::assertSame(280000.0, $catalog['sofa_3']['price']);
        self::assertArrayNotHasKey('sand_m3', $catalog, 'no invented sand price');
        foreach ($catalog as $item) {
            self::assertSame('صنعاء', $item['region']);
            self::assertSame('YER', $item['currency']);
            self::assertNotEmpty($item['source_name'], 'every price documents its source');
            self::assertNotEmpty($item['price_date'], 'every price documents its date');
        }

        // Seeding never overwrites an updated price.
        $model = new MarketCatalog($this->pdo);
        self::assertTrue($model->upsertPrice('cement_bag', 4300.0, 'مصدر أحدث', null, '2027-01-02'));
        $this->market->ensureSeeded($this->pdo);
        self::assertSame(4300.0, $model->find('cement_bag')['price']);
        $history = $this->pdo->query("SELECT * FROM market_price_history WHERE item_key = 'cement_bag'")->fetchAll();
        self::assertCount(1, $history);
        self::assertSame(4150.0, (float) $history[0]['old_price']);
        self::assertSame(4300.0, (float) $history[0]['new_price']);
        // Unchanged price writes no history.
        self::assertFalse($model->upsertPrice('cement_bag', 4300.0, 'مصدر أحدث', null, '2027-01-02'));
        self::assertCount(1, $this->pdo->query('SELECT * FROM market_price_history')->fetchAll());
    }

    public function testFurnitureCatalogPricedAndUnpricedHonestly(): void
    {
        $furniture = $this->market->furnitureCatalog();
        $byKey = array_column($furniture, null, 'key');
        self::assertSame(280000.0, $byKey['sofa_3']['price']);
        self::assertSame(850000.0, $byKey['bedroom_set']['price']);
        self::assertNull($byKey['coffee_table']['price'], 'no invented price');
        self::assertNull($byKey['wardrobe']['price']);
        self::assertNull($byKey['kitchen_counter']['price']);
        self::assertNull($byKey['bathroom_fixture']['price']);
        self::assertNull($byKey['armchair']['price'], 'no documented single-chair price');
        foreach ($furniture as $item) {
            self::assertContains($item['type'], PlanValidator::FURNITURE_TYPES);
            self::assertNotEmpty($item['rooms']);
            foreach ($item['rooms'] as $roomType) {
                self::assertContains($roomType, PlanValidator::ROOM_TYPES);
            }
            self::assertGreaterThan(0, $item['width']);
            self::assertGreaterThan(0, $item['depth']);
        }
    }

    public function testFinalPricePositiveAndConsistent(): void
    {
        $project = ['land_length' => 20, 'land_width' => 15, 'building_area' => 120];
        $plan = $this->validator->validate($this->generator->generateBuilderPlan($project, $this->needs(), 2));
        $catalog = $this->market->catalog($this->pdo);
        $service = new FinalPriceService();

        $price = $service->price($plan, $catalog, 'medium');
        self::assertGreaterThan(0, $price['total']);
        self::assertEqualsWithDelta(
            $price['structure'] + $price['finishing'] + $price['furniture'],
            $price['total'],
            0.01,
            'total = structure + finishing + furniture'
        );
        $lineSum = array_sum(array_column($price['lines'], 'amount'));
        self::assertEqualsWithDelta($lineSum, $price['total'], 0.01, 'lines sum to the total');
        foreach (['structure', 'finishing', 'furniture'] as $category) {
            $sum = array_sum(array_map(
                static fn (array $line): float => $line['category'] === $category ? $line['amount'] : 0.0,
                $price['lines']
            ));
            self::assertEqualsWithDelta($sum, $price[$category], 0.01, $category . ' lines sum');
        }
        // Two floors of 120 m² footprint.
        self::assertEqualsWithDelta(240.0, $price['slab_area'], 1.0);
        self::assertGreaterThan(0, $price['window_area']);
        self::assertNotEmpty($price['assumptions']);
        self::assertNotEmpty($price['updated_at']);
        self::assertStringContainsString('صنعاء', $price['source_summary']);
        // Tile is inside the finishing package, never a separate line.
        foreach ($price['lines'] as $line) {
            self::assertStringNotContainsString('بلاط', $line['label']);
        }
        // Labor is labeled a planning assumption, not a market price.
        $labor = array_values(array_filter($price['lines'], static fn (array $l): bool => str_contains($l['label'], 'أجور')));
        self::assertCount(1, $labor);
        self::assertStringContainsString('افتراض تخطيطي', (string) $labor[0]['source']);
        self::assertNull($labor[0]['price_date']);

        // Finish level moves the total in the expected direction.
        self::assertLessThan($price['total'], $service->price($plan, $catalog, 'economic')['total']);
        self::assertGreaterThan($price['total'], $service->price($plan, $catalog, 'luxury')['total']);

        // Missing core price fails loudly instead of pricing at zero.
        $broken = $catalog;
        unset($broken['steel_ton']);
        $this->expectException(InvalidArgumentException::class);
        $service->price($plan, $broken, 'medium');
    }

    public function testParseSourceHtmlExtractsSanaaPricesOnly(): void
    {
        $html = '<html><body><div>09/09/2026</div>'
            . '<p>إرتفاع أسعار حديد التسليح الخامري ديلر التركي في صنعاء وذمار وإب وعدن اليوم الأربعاء تاريخ 2026/09/09</p>'
            . '<p>أولاً صنعاء: ضغط 40 حديد تركي ديلر من مقاس 12 مم إلى مقاس 18 مم السعر باليمني: 396,200 ألف ر.ي السعر بالسعودي: 2,830 ر.س</p>'
            . '<p>ثانياً ذمار: حديد تركي ديلر من مقاس 12 مم إلى مقاس 18 مم السعر باليمني: 999,999 ألف ر.ي</p>'
            . '<p>نشرة أسعار الإسمنت في صنعاء وذمار اليوم السبت بتاريخ 2026/09/05</p>'
            . '<p>أولاً صنعاء: أسمنت الوطنية الأحمر السعر باليمني: 4,700 ألف ر.ي أسمنت الوطنية الأخضر السعر باليمني: 4,600 ألف ر.ي</p>'
            . '<p>ثانياً ذمار: أسمنت الوطنية الأخضر السعر باليمني: 9,999 ألف ر.ي</p>'
            . '</body></html>';
        $parsed = $this->market->parseSourceHtml($html);
        self::assertSame(396200.0, $parsed['steel_ton']['price'], 'Sanaa steel, not Dhamar');
        self::assertSame('2026-09-09', $parsed['steel_ton']['price_date']);
        self::assertSame(4600.0, $parsed['cement_bag']['price'], 'green cement in Sanaa, not red, not Dhamar');
        self::assertSame('2026-09-05', $parsed['cement_bag']['price_date']);

        self::assertSame([], $this->market->parseSourceHtml('<html><body>لا أسعار هنا</body></html>'));
    }

    public function testUpdateFromInternetAppliesQuarantinesAndKeepsOldOnFailure(): void
    {
        $this->market->ensureSeeded($this->pdo);
        $model = new MarketCatalog($this->pdo);

        // Fetch failure: old documented prices stay, run is audit-logged.
        $failed = $this->market->updateFromInternet($this->pdo, static function (): string {
            throw new \RuntimeException('network down');
        });
        self::assertFalse($failed['ok']);
        self::assertSame(0, $failed['updated']);
        self::assertSame(4150.0, $model->find('cement_bag')['price']);

        // Sane newer bulletin applies with history.
        $html = 'نشرة في صنعاء تاريخ 2026/12/28 أولاً صنعاء: أسمنت الوطنية الأخضر السعر باليمني: 4,300 ألف ر.ي'
            . ' حديد تركي من مقاس 12 مم إلى مقاس 18 مم السعر باليمني: 410,000 ألف ر.ي';
        $ok = $this->market->updateFromInternet($this->pdo, static fn (): string => $html);
        self::assertTrue($ok['ok']);
        self::assertSame(2, $ok['updated']);
        self::assertSame(4300.0, $model->find('cement_bag')['price']);
        self::assertSame('2026-12-28', $model->find('cement_bag')['price_date']);
        self::assertSame(410000.0, $model->find('steel_ton')['price']);
        self::assertSame(2, (int) $this->pdo->query('SELECT COUNT(*) FROM market_price_history')->fetchColumn());

        // A >30% jump is quarantined, never published.
        $jump = 'نشرة في صنعاء تاريخ 2026/12/29 أولاً صنعاء: أسمنت الوطنية الأخضر السعر باليمني: 8,000 ألف ر.ي';
        $quarantined = $this->market->updateFromInternet($this->pdo, static fn (): string => $jump);
        self::assertSame(0, $quarantined['updated']);
        self::assertCount(1, $quarantined['quarantined']);
        self::assertSame('cement_bag', $quarantined['quarantined'][0]['key']);
        self::assertSame(4300.0, $model->find('cement_bag')['price'], 'quarantined price not published');

        $runs = $this->pdo->query('SELECT status FROM price_update_runs ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['failed', 'success', 'quarantined'], $runs);
    }

    public function testValidatorV3KeepsTypeAndCatalogKeyAndV1StillWorks(): void
    {
        $v3 = [
            'schema_version' => 3, 'unit' => 'meter',
            'floors' => [[
                'id' => 'floor_1', 'name' => 'الأرضي', 'elevation' => 0, 'height' => 3.2,
                'walls' => [],
                'rooms' => [[
                    'id' => 'room_1', 'name' => 'مجلس', 'type' => 'majlis',
                    'x' => 0.2, 'y' => 0.2, 'width' => 5, 'depth' => 4, 'height' => 3.2,
                ]],
                'furniture' => [[
                    'id' => 'furn_1', 'type' => 'sofa', 'x' => 0.5, 'y' => 0.5,
                    'width' => 2.2, 'depth' => 0.9, 'rotation' => 0, 'locked' => false,
                    'label' => 'كنبة', 'catalog_key' => 'sofa_3', 'room_id' => 'room_1',
                ]],
            ]],
            'dimensions' => [],
        ];
        $validated = $this->validator->validate($v3);
        self::assertSame(3, $validated['schema_version']);
        self::assertSame('majlis', $validated['floors'][0]['rooms'][0]['type']);
        self::assertSame('sofa_3', $validated['floors'][0]['furniture'][0]['catalog_key']);
        self::assertSame('room_1', $validated['floors'][0]['furniture'][0]['room_id']);

        // v1 without furniture/type stays v1; v2 with furniture stays v2.
        $v1 = $v3;
        $v1['schema_version'] = 1;
        unset($v1['floors'][0]['rooms'][0]['type']);
        $v1['floors'][0]['furniture'] = [];
        $validatedV1 = $this->validator->validate($v1);
        self::assertSame(1, $validatedV1['schema_version']);
        self::assertArrayNotHasKey('type', $validatedV1['floors'][0]['rooms'][0]);

        $v2 = $v1;
        $v2['schema_version'] = 2;
        $v2['floors'][0]['furniture'] = [[
            'id' => 'furn_1', 'type' => 'sofa', 'x' => 0.5, 'y' => 0.5,
            'width' => 2.2, 'depth' => 0.9, 'rotation' => 0, 'locked' => false, 'label' => 'كنبة',
        ]];
        $validatedV2 = $this->validator->validate($v2);
        self::assertSame(2, $validatedV2['schema_version']);
        self::assertArrayNotHasKey('catalog_key', $validatedV2['floors'][0]['furniture'][0]);

        // Invalid room type / catalog key / dangling room_id are rejected.
        foreach ([
            static function (array $plan): array { $plan['floors'][0]['rooms'][0]['type'] = 'castle'; return $plan; },
            static function (array $plan): array { $plan['floors'][0]['furniture'][0]['catalog_key'] = 'Bad Key!'; return $plan; },
            static function (array $plan): array { $plan['floors'][0]['furniture'][0]['room_id'] = 'room_99'; return $plan; },
        ] as $mutate) {
            try {
                $this->validator->validate($mutate($v3));
                self::fail('invalid v3 field must be rejected');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testJourneyLinksPointToCustomizeAndSuggestionsPages(): void
    {
        self::assertSame('/journey/customize?project_id=7', JourneyService::link('customize', 7, 42));
        self::assertSame('/journey/suggestions?project_id=7', JourneyService::link('plan_suggestions', 7));
        // Other stages unchanged.
        self::assertSame('/plans/3d?id=42', JourneyService::link('view_3d', 7, 42));
    }

    public function testMigration010ColumnsExist(): void
    {
        $columns = array_column(
            $this->pdo->query('PRAGMA table_info(projects)')->fetchAll(),
            'name'
        );
        foreach (['building_length', 'building_width', 'finish_level'] as $column) {
            self::assertContains($column, $columns);
        }
        foreach (['market_catalog_items', 'market_price_history', 'price_update_runs'] as $table) {
            $count = (int) $this->pdo->query(
                "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = '" . $table . "'"
            )->fetchColumn();
            self::assertSame(1, $count, $table . ' exists');
        }
    }
}
