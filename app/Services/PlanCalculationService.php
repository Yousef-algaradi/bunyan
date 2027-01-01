<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Engineering quantity estimation from a saved plan document (Plan Schema v1).
 * The same JSON the 2D editor writes and the 3D view reads is the only input;
 * there is no separate conflicting data. User assumptions (block size, joints,
 * waste, consumption coefficients, concrete element dimensions) are explicit
 * inputs — missing ones produce "incomplete" results, never invented numbers.
 */
final class PlanCalculationService
{
    public const BASES = [
        'net_wall_area' => 'مساحة الجدران الصافية (م²)',
        'gross_wall_area' => 'مساحة الجدران الإجمالية (م²)',
        'rooms_area' => 'مساحة الغرف (م²)',
        'wall_volume' => 'حجم الجدران (م³)',
        'openings_area' => 'مساحة الفتحات (م²)',
    ];

    /**
     * @param array<string,mixed> $plan validated plan document
     * @param array<string,mixed> $assumptions user inputs (see normalizeAssumptions)
     * @return array<string,mixed>
     */
    public function calculate(array $plan, array $assumptions): array
    {
        $assumptions = self::normalizeAssumptions($assumptions);
        $floors = [];
        $totals = [
            'rooms_area' => 0.0, 'rooms_count' => 0,
            'walls_count' => 0, 'walls_length' => 0.0,
            'gross_wall_area' => 0.0, 'openings_area' => 0.0,
            'net_wall_area' => 0.0, 'wall_volume' => 0.0, 'openings_count' => 0,
        ];
        foreach (($plan['floors'] ?? []) as $floor) {
            $rooms = [];
            $roomsArea = 0.0;
            foreach (($floor['rooms'] ?? []) as $room) {
                $area = AreaCalculator::rectangle((float) $room['width'], (float) $room['depth']);
                $rooms[] = [
                    'id' => (string) $room['id'], 'name' => (string) $room['name'],
                    'width' => (float) $room['width'], 'depth' => (float) $room['depth'],
                    'height' => (float) $room['height'], 'area' => $area, 'unit' => 'م²',
                    'formula' => 'مساحة الغرفة = العرض × العمق',
                ];
                $roomsArea += $area;
            }
            $walls = [];
            $floorTotals = ['gross' => 0.0, 'openings' => 0.0, 'net' => 0.0, 'volume' => 0.0, 'length' => 0.0];
            foreach (($floor['walls'] ?? []) as $wall) {
                $summary = WallCalculator::summarize($wall);
                $walls[] = $summary;
                $floorTotals['gross'] += $summary['gross_area'];
                $floorTotals['openings'] += $summary['openings_area'];
                $floorTotals['net'] += $summary['net_area'];
                $floorTotals['volume'] += $summary['volume'];
                $floorTotals['length'] += $summary['length'];
                $totals['openings_count'] += $summary['openings_count'];
            }
            $floors[] = [
                'id' => (string) ($floor['id'] ?? ''), 'name' => (string) ($floor['name'] ?? ''),
                'elevation' => (float) ($floor['elevation'] ?? 0), 'height' => (float) ($floor['height'] ?? 0),
                'rooms' => $rooms, 'rooms_area' => round($roomsArea, 3),
                'walls' => $walls,
                'gross_wall_area' => round($floorTotals['gross'], 3),
                'openings_area' => round($floorTotals['openings'], 3),
                'net_wall_area' => round($floorTotals['net'], 3),
                'wall_volume' => round($floorTotals['volume'], 3),
                'walls_length' => round($floorTotals['length'], 3),
            ];
            $totals['rooms_area'] += $roomsArea;
            $totals['rooms_count'] += count($rooms);
            $totals['walls_count'] += count($walls);
            $totals['walls_length'] += $floorTotals['length'];
            $totals['gross_wall_area'] += $floorTotals['gross'];
            $totals['openings_area'] += $floorTotals['openings'];
            $totals['net_wall_area'] += $floorTotals['net'];
            $totals['wall_volume'] += $floorTotals['volume'];
        }
        foreach ($totals as $key => $value) {
            if (is_float($value)) {
                $totals[$key] = round($value, 3);
            }
        }

        $block = $assumptions['block'];
        $blocks = BlockCalculator::estimate(
            $totals['net_wall_area'],
            $block['length'], $block['height'], $block['joint'], $block['waste_percent']
        );
        $concrete = ConcreteEstimator::estimate(
            $assumptions['concrete']['elements'],
            $assumptions['concrete']['waste_percent']
        );

        $bases = [
            'net_wall_area' => $totals['net_wall_area'],
            'gross_wall_area' => $totals['gross_wall_area'],
            'rooms_area' => $totals['rooms_area'],
            'wall_volume' => $totals['wall_volume'],
            'openings_area' => $totals['openings_area'],
        ];
        $materials = [];
        foreach ($assumptions['materials'] as $row) {
            $basis = $row['basis'];
            $estimate = MaterialEstimator::estimate(
                $bases[$basis] ?? null,
                $row['coefficient'],
                $row['waste_percent'],
                $row['unit'],
                self::BASES[$basis] ?? $basis
            );
            $materials[] = array_merge($estimate, [
                'name' => $row['name'], 'basis' => $basis,
                'basis_label' => self::BASES[$basis] ?? $basis,
                'material_id' => $row['material_id'], 'stage_id' => $row['stage_id'],
                'notes' => $row['notes'],
            ]);
        }

        $incomplete = [];
        if ($totals['walls_count'] === 0) {
            $incomplete[] = 'المخطط لا يحتوي جدراناً بعد؛ ارسم الجدران في محرر 2D واحفظ قبل الحساب.';
        }
        if (!$blocks['complete']) {
            $incomplete[] = 'عدد البلوك غير مكتمل — مدخلات ناقصة: ' . implode('، ', $blocks['missing']) . '.';
        }
        if (!$concrete['complete']) {
            $incomplete[] = 'حجم الخرسانة غير مكتمل — مدخلات ناقصة: ' . implode('، ', $concrete['missing']) . '.';
        }
        foreach ($materials as $material) {
            if (!$material['complete']) {
                $incomplete[] = 'كمية «' . $material['name'] . '» غير مكتملة — مدخلات ناقصة: ' . implode('، ', $material['missing']) . '.';
            }
        }

        return [
            'floors' => $floors,
            'totals' => $totals,
            'blocks' => $blocks,
            'concrete' => $concrete,
            'materials' => $materials,
            'assumptions' => $assumptions,
            'incomplete' => $incomplete,
            'disclaimer' => 'كل النتائج تقديرية للمساعدة في التخطيط فقط، وليست تصاميم تنفيذية للأساسات أو الأعمدة أو الكمرات أو التسليح. اعتماد التصميم الإنشائي النهائي يتطلب مراجعة مهندس مدني مختص.',
        ];
    }

    /**
     * Normalizes raw form/JSON assumptions into typed values; empty strings
     * become null so missing inputs stay visibly missing.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function normalizeAssumptions(array $input): array
    {
        $block = is_array($input['block'] ?? null) ? $input['block'] : [];
        $concrete = is_array($input['concrete'] ?? null) ? $input['concrete'] : [];
        $elements = [];
        foreach ((is_array($concrete['elements'] ?? null) ? $concrete['elements'] : []) as $element) {
            if (!is_array($element)) {
                continue;
            }
            $name = trim((string) ($element['name'] ?? ''));
            $length = self::numOrNull($element['length'] ?? null);
            $width = self::numOrNull($element['width'] ?? null);
            $height = self::numOrNull($element['height'] ?? null);
            $count = self::numOrNull($element['count'] ?? null);
            if ($name === '' && $length === null && $width === null && $height === null) {
                continue; // blank template row
            }
            $elements[] = [
                'name' => $name !== '' ? $name : 'عنصر خرساني',
                'length' => $length, 'width' => $width, 'height' => $height,
                'count' => $count === null ? null : (int) $count,
            ];
        }
        $materials = [];
        foreach ((is_array($input['materials'] ?? null) ? $input['materials'] : []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $basis = (string) ($row['basis'] ?? 'net_wall_area');
            if (!isset(self::BASES[$basis])) {
                throw new InvalidArgumentException('أساس حساب كمية «' . $name . '» غير صالح.');
            }
            $materials[] = [
                'name' => mb_substr($name, 0, 190),
                'basis' => $basis,
                'coefficient' => self::numOrNull($row['coefficient'] ?? null),
                'unit' => mb_substr(trim((string) ($row['unit'] ?? '')), 0, 40),
                'waste_percent' => self::numOrNull($row['waste_percent'] ?? null) ?? 0.0,
                'material_id' => self::idOrNull($row['material_id'] ?? null),
                'stage_id' => self::idOrNull($row['stage_id'] ?? null),
                'notes' => mb_substr(trim((string) ($row['notes'] ?? '')), 0, 500),
            ];
        }
        return [
            'block' => [
                'length' => self::numOrNull($block['length'] ?? null),
                'height' => self::numOrNull($block['height'] ?? null),
                'joint' => self::numOrNull($block['joint'] ?? null),
                'waste_percent' => self::numOrNull($block['waste_percent'] ?? null) ?? 0.0,
                'material_id' => self::idOrNull($block['material_id'] ?? null),
                'stage_id' => self::idOrNull($block['stage_id'] ?? null),
            ],
            'concrete' => [
                'elements' => $elements,
                'waste_percent' => self::numOrNull($concrete['waste_percent'] ?? null) ?? 0.0,
                'material_id' => self::idOrNull($concrete['material_id'] ?? null),
                'stage_id' => self::idOrNull($concrete['stage_id'] ?? null),
            ],
            'materials' => $materials,
        ];
    }

    private static function numOrNull(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            throw new InvalidArgumentException('قيمة رقمية غير صالحة في افتراضات الحساب: ' . (string) $value);
        }
        return (float) $value;
    }

    private static function idOrNull(mixed $value): ?int
    {
        $id = (int) ($value ?? 0);
        return $id > 0 ? $id : null;
    }
}
