<?php
declare(strict_types=1);

namespace Tests;

use App\Services\PlanValidator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Schema v2 furniture: floors[].furniture[] with backward compatibility for v1.
 * Pure validator tests (no database) mirroring the editor's save payloads.
 */
final class PlanFurnitureTest extends TestCase
{
    private PlanValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new PlanValidator();
    }

    /** @return array<string,mixed> a legacy v1 plan without any furniture key */
    private function legacyPlan(): array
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
                     ]],
                ],
                'rooms' => [
                    ['id' => 'room_1', 'name' => 'مجلس', 'x' => 0.2, 'y' => 0.2, 'width' => 5, 'depth' => 4, 'height' => 3.2],
                ],
            ]],
            'dimensions' => [],
        ];
    }

    /** @return array<string,mixed> */
    private function sofa(array $overrides = []): array
    {
        return array_merge([
            'id' => 'sofa_1', 'type' => 'sofa', 'x' => 1.5, 'y' => 2.0,
            'width' => 2.2, 'depth' => 0.95, 'rotation' => 90, 'locked' => false, 'label' => 'كنبة المجلس',
        ], $overrides);
    }

    public function testLegacyV1PlanWithoutFurnitureStaysV1(): void
    {
        $plan = $this->validator->validate($this->legacyPlan());
        self::assertSame(1, $plan['schema_version']);
        self::assertSame([], $plan['floors'][0]['furniture']);
        self::assertSame('wall_1', $plan['floors'][0]['walls'][0]['id']);
        self::assertSame(5.0, $plan['floors'][0]['rooms'][0]['width']);
    }

    public function testV2PlanWithFurnitureIsNormalized(): void
    {
        $input = $this->legacyPlan();
        $input['schema_version'] = 2;
        $input['floors'][0]['furniture'] = [
            $this->sofa(),
            // Optional fields omitted: rotation/locked/label get safe defaults.
            ['id' => 'stair_1', 'type' => 'stair', 'x' => 6, 'y' => 1, 'width' => 1, 'depth' => 3.5],
        ];
        $plan = $this->validator->validate($input);
        self::assertSame(2, $plan['schema_version']);
        $sofa = $plan['floors'][0]['furniture'][0];
        self::assertSame('sofa', $sofa['type']);
        self::assertSame(1.5, $sofa['x']);
        self::assertSame(2.2, $sofa['width']);
        self::assertSame(90.0, $sofa['rotation']);
        self::assertFalse($sofa['locked']);
        self::assertSame('كنبة المجلس', $sofa['label']);
        $stair = $plan['floors'][0]['furniture'][1];
        self::assertSame(0.0, $stair['rotation']);
        self::assertFalse($stair['locked']);
        self::assertSame('', $stair['label']);
    }

    public function testFurnitureSentWithV1UpgradesOutputToV2(): void
    {
        $input = $this->legacyPlan(); // schema_version = 1
        $input['floors'][0]['furniture'] = [$this->sofa(['locked' => true])];
        $plan = $this->validator->validate($input);
        self::assertSame(2, $plan['schema_version']);
        self::assertTrue($plan['floors'][0]['furniture'][0]['locked']);
    }

    public function testV2WithoutFurnitureStaysV2AndUnknownVersionRejected(): void
    {
        $input = $this->legacyPlan();
        $input['schema_version'] = 2;
        $input['floors'][0]['furniture'] = [];
        self::assertSame(2, $this->validator->validate($input)['schema_version']);

        // Schema v3 is valid since builder v3; v4 is still unknown.
        $input['schema_version'] = 4;
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate($input);
    }

    public function testAllDocumentedFurnitureTypesAccepted(): void
    {
        $types = ['sofa', 'armchair', 'bed', 'table', 'dining_table', 'chair', 'wardrobe',
                  'desk', 'kitchen_counter', 'bathroom_fixture', 'stair', 'tv_unit', 'rug'];
        $input = $this->legacyPlan();
        $input['schema_version'] = 2;
        $input['floors'][0]['furniture'] = array_map(
            static fn (string $type, int $i): array => [
                'id' => 'item_' . $i, 'type' => $type, 'x' => $i, 'y' => 1,
                'width' => 1, 'depth' => 1, 'rotation' => 359, 'locked' => false, 'label' => $type,
            ],
            $types,
            array_keys($types)
        );
        $plan = $this->validator->validate($input);
        self::assertCount(count($types), $plan['floors'][0]['furniture']);
    }

    public function testRejectsUnknownFurnitureType(): void
    {
        $input = $this->legacyPlan();
        $input['schema_version'] = 2;
        $input['floors'][0]['furniture'] = [$this->sofa(['type' => 'jacuzzi'])];
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/نوع أثاث غير معروف/');
        $this->validator->validate($input);
    }

    public function testRejectsInvalidFurnitureDimensionsAndCoordinates(): void
    {
        foreach ([
            ['width' => 0.1],   // below 0.2 m minimum
            ['depth' => 20.5],  // above 20 m maximum
            ['width' => -1],
            ['x' => 501],
            ['y' => -501],
            ['rotation' => 360],
            ['rotation' => -45],
            ['locked' => 'yes'],
            ['label' => str_repeat('أ', 81)],
        ] as $bad) {
            $input = $this->legacyPlan();
            $input['schema_version'] = 2;
            $input['floors'][0]['furniture'] = [$this->sofa($bad)];
            try {
                $this->validator->validate($input);
                self::fail('Expected rejection for ' . json_encode($bad, JSON_UNESCAPED_UNICODE));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testRejectsFurnitureIdDuplicatedWithWall(): void
    {
        $input = $this->legacyPlan();
        $input['schema_version'] = 2;
        $input['floors'][0]['furniture'] = [$this->sofa(['id' => 'wall_1'])];
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/معرف مكرر/');
        $this->validator->validate($input);
    }

    public function testRejectsMoreThan500FurnitureItemsPerFloor(): void
    {
        $input = $this->legacyPlan();
        $input['schema_version'] = 2;
        $input['floors'][0]['furniture'] = array_map(
            static fn (int $i): array => [
                'id' => 'chair_' . $i, 'type' => 'chair', 'x' => 1, 'y' => 1,
                'width' => 0.5, 'depth' => 0.5, 'rotation' => 0, 'locked' => false, 'label' => '',
            ],
            range(1, 501)
        );
        $this->expectException(InvalidArgumentException::class);
        $this->validator->validate($input);
    }
}
