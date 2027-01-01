<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Deterministic floor-plan suggestion generator (plan schema v2 + furniture).
 *
 * Same inputs always produce the same three options. Rooms are rectangular
 * tiles inside the building outline (no overlaps), exterior walls are 0.20 m,
 * interior walls 0.15 m on shared room edges, doors sit on interior walls
 * (spanning tree from the entry room) and windows on exterior walls.
 * The current PlanValidator accepts schema v1; the coordinator extends it to
 * v2 + furniture, so generated plans keep the exact v1 field shape plus a
 * floors[0].furniture list and schema_version = 2.
 */
final class PlanGeneratorService
{
    private const EXTERIOR_THICKNESS = 0.2;
    private const INTERIOR_THICKNESS = 0.15;
    private const SETBACK = 1.5;
    private const FLOOR_HEIGHT = 3.2;

    private const WEIGHTS = [
        'majlis' => 20.0, 'living' => 22.0, 'kitchen' => 11.0,
        'bedroom' => 14.0, 'bathroom' => 5.0,
    ];

    /**
     * @param array<string,mixed> $project project row (land_length/land_width, optional building_length/building_width)
     * @param array<string,mixed> $needs   project_needs row
     * @return array<int,array<string,mixed>> three options
     */
    public function generate(array $project, array $needs): array
    {
        [$width, $depth, $dimensionNotes] = $this->buildingDimensions($project);
        [$counts, $needNotes] = $this->normalizeNeeds($needs, ($width - 0.4) * ($depth - 0.4));
        $rooms = $this->roomSpecs($counts);
        $byType = [];
        foreach ($rooms as $room) {
            $byType[$room['type']][] = $room;
        }
        $parking = !empty($needs['parking']);
        $preferences = is_string($needs['preferences'] ?? null) ? trim($needs['preferences']) : '';

        $variants = [
            [
                'key' => 'traditional', 'title' => 'التقليدي — مجلس أمامي منفصل',
                'description' => 'مجلس وصالة في الواجهة الأمامية بمدخل مستقل للضيوف، وغرف النوم في الخلف لخصوصية أكبر للعائلة.',
                'features' => ['مجلس منفصل عند المدخل لاستقبال الضيوف دون المرور بغرف العائلة', 'غرف النوم مجمعة في الخلف بعيداً عن المدخل', 'المطبخ والحمام في الوسط لخدمة الطرفين'],
                'orientation' => 'rows', 'bands' => $this->traditionalBands($byType),
            ],
            [
                'key' => 'open', 'title' => 'المفتوح — صالة ومطبخ مفتوحان',
                'description' => 'صالة معيشة واسعة مفتوحة على المطبخ بفتحة عريضة، والمجلس والخدمات في المنتصف، وغرف النوم في جناح جانبي هادئ.',
                'features' => ['فتحة واسعة بين الصالة والمطبخ لإحساس بالاتساع والتواصل', 'جناح غرف نوم جانبي منفصل عن منطقة الاستقبال', 'إضاءة طبيعية من جهتين لمنطقة المعيشة'],
                'orientation' => 'cols', 'bands' => $this->openBands($byType),
            ],
            [
                'key' => 'family', 'title' => 'العائلي — غرف حول صالة وسطية',
                'description' => 'مجلس وصالة عائلية على المحور الوسطي للبيت، تتوزع غرف النوم والحمامات حولهما من الجانبين والمطبخ في الخلف الجانبي.',
                'features' => ['المجلس والصالة على محور وسطي يجمع العائلة ويقصر مسافات الحركة', 'غرف النوم موزعة على الجانبين لخصوصية كل غرفة', 'مطبخ خلفي جانبي قريب من الصالة وبعيد عن المدخل'],
                'orientation' => 'cols', 'bands' => $this->familyBands($byType),
            ],
        ];

        $options = [];
        foreach ($variants as $variant) {
            $notes = array_merge($dimensionNotes, $needNotes);
            if ($parking) {
                $notes[] = 'الموقف المطلوب خارجي ضمن الارتداد أمام المبنى، ولم يُحتسب من مساحة الغرف.';
            }
            if ($preferences !== '') {
                $notes[] = 'تفضيلاتك المسجلة: ' . $preferences;
            }
            // Extreme aspect ratios flip the band direction so rooms stay usable.
            $orientation = $variant['orientation'];
            if ($orientation === 'cols' && $depth < $width * 0.45) {
                $orientation = 'rows';
            } elseif ($orientation === 'rows' && $width < $depth * 0.45) {
                $orientation = 'cols';
            }
            $rects = $this->layout($orientation, $this->rebalanceBands($variant['bands']), $width, $depth);
            $options[] = [
                'key' => $variant['key'],
                'title' => $variant['title'],
                'description' => $variant['description'],
                'features' => $variant['features'],
                'notes' => $notes,
                'plan' => $this->buildPlan($rects, $width, $depth, $variant['key']),
                'rooms_summary' => array_map(static fn (array $r): array => [
                    'name' => $r['name'],
                    'width' => round($r['width'], 2),
                    'depth' => round($r['depth'], 2),
                    'area' => round($r['width'] * $r['depth'], 2),
                ], $rects),
                'total_area' => round($width * $depth, 2),
                'building_length' => round($width, 2),
                'building_width' => round($depth, 2),
            ];
        }
        return $options;
    }

    /**
     * Building outline: explicit building_length/building_width when present,
     * else land dimensions minus a 1.5 m setback on every side, else a
     * declared 12x10 m default. (projects has no building_length columns yet;
     * land_length/land_width/building_area are the real columns.)
     *
     * @param array<string,mixed> $project @return array{0:float,1:float,2:string[]}
     */
    private function buildingDimensions(array $project): array
    {
        $notes = [];
        $buildingLength = (float) ($project['building_length'] ?? 0);
        $buildingWidth = (float) ($project['building_width'] ?? 0);
        $landLength = (float) ($project['land_length'] ?? 0);
        $landWidth = (float) ($project['land_width'] ?? 0);

        if ($buildingLength > 0 && $buildingWidth > 0) {
            $width = $buildingLength;
            $depth = $buildingWidth;
            $notes[] = 'أبعاد المبنى من أبعاد البناء المسجلة في المشروع (' . $this->fmt($width) . ' × ' . $this->fmt($depth) . ' م).';
        } elseif ($landLength > 0 && $landWidth > 0) {
            $width = $landLength - 2 * self::SETBACK;
            $depth = $landWidth - 2 * self::SETBACK;
            $notes[] = 'أبعاد المبنى من أبعاد الأرض (' . $this->fmt($landLength) . ' × ' . $this->fmt($landWidth)
                . ' م) بعد ارتداد ' . $this->fmt(self::SETBACK) . ' م من كل جهة.';
            if ($width < 5.0 || $depth < 5.0) {
                $notes[] = 'الأرض ضيقة، فقلّص الارتداد فعلياً حتى لا يقل بُعد المبنى عن 5 م؛ راجع اشتراطات الارتداد المحلية قبل التنفيذ.';
            }
            $width = max(5.0, $width);
            $depth = max(5.0, $depth);
        } elseif ((float) ($project['building_area'] ?? 0) > 0) {
            $area = (float) $project['building_area'];
            $width = sqrt($area * 1.2);
            $depth = $area / $width;
            $notes[] = 'اشتُقت أبعاد المبنى من مساحة البناء المسجلة (' . $this->fmt($area) . ' م²) بنسبة طول إلى عرض تقريبية، لعدم تسجيل أبعاد الأرض.';
        } else {
            $width = 12.0;
            $depth = 10.0;
            $notes[] = 'لا توجد أبعاد أرض أو بناء مسجلة في المشروع، فاستُخدم افتراض صريح 12 × 10 م؛ حدّث بيانات الأرض لإعادة توليد أدق.';
        }

        $clampedWidth = max(5.0, min(60.0, $width));
        $clampedDepth = max(5.0, min(60.0, $depth));
        if ($clampedWidth !== $width || $clampedDepth !== $depth) {
            $notes[] = 'قُيّدت أبعاد المبنى إلى حدود منطقية (5–60 م لكل بُعد).';
        }
        return [round($clampedWidth, 2), round($clampedDepth, 2), $notes];
    }

    /**
     * @param array<string,mixed> $needs
     * @return array{0:array<string,int>,1:string[]} counts by type + notes
     */
    private function normalizeNeeds(array $needs, float $interiorArea): array
    {
        $notes = [];
        $counts = [
            'bedroom' => (int) ($needs['bedrooms'] ?? 3),
            'majlis' => (int) ($needs['majlis'] ?? 1),
            'living' => (int) ($needs['living_rooms'] ?? 1),
            'kitchen' => (int) ($needs['kitchens'] ?? 1),
            'bathroom' => (int) ($needs['bathrooms'] ?? 2),
        ];
        $limits = ['bedroom' => [1, 6], 'majlis' => [0, 2], 'living' => [0, 2], 'kitchen' => [1, 2], 'bathroom' => [1, 4]];
        foreach ($limits as $type => [$min, $max]) {
            $clamped = max($min, min($max, $counts[$type]));
            if ($clamped !== $counts[$type]) {
                $notes[] = 'عُدّل عدد «' . $this->typeLabel($type) . '» من ' . $counts[$type] . ' إلى ' . $clamped . ' ضمن الحدود المنطقية لطابق واحد.';
                $counts[$type] = $clamped;
            }
        }
        if ($counts['majlis'] === 0 && $counts['living'] === 0) {
            $counts['living'] = 1;
            $notes[] = 'أُضيفت صالة معيشة واحدة لأن الاحتياجات لم تتضمن مجلساً ولا صالة.';
        }

        // Shrink/merge explicitly instead of emitting impossible dimensions.
        $maxRooms = max(4, (int) floor($interiorArea / 7.0));
        $reductionOrder = ['bedroom', 'bathroom', 'majlis', 'living', 'kitchen', 'bedroom', 'bathroom'];
        $guard = 0;
        while (array_sum($counts) > $maxRooms && $guard++ < 30) {
            $reduced = false;
            foreach ($reductionOrder as $type) {
                $floor = $type === 'majlis' || $type === 'living' ? 0 : 1;
                if ($counts['majlis'] + $counts['living'] <= 1 && ($type === 'majlis' || $type === 'living')) {
                    continue;
                }
                if ($counts[$type] > $floor) {
                    $counts[$type]--;
                    $notes[] = 'المساحة المتاحة (' . $this->fmt($interiorArea) . ' م² تقريباً) لا تتسع لكل الاحتياجات بأبعاد مريحة، فقُلّص عدد «'
                        . $this->typeLabel($type) . '» إلى ' . $counts[$type] . '.';
                    $reduced = true;
                    break;
                }
            }
            if (!$reduced) {
                break;
            }
        }
        return [$counts, $notes];
    }

    private function typeLabel(string $type): string
    {
        return ['bedroom' => 'غرف النوم', 'majlis' => 'المجلس', 'living' => 'الصالات', 'kitchen' => 'المطابخ', 'bathroom' => 'الحمامات'][$type] ?? $type;
    }

    /** @param array<string,int> $counts @return array<int,array{type:string,name:string,weight:float}> */
    private function roomSpecs(array $counts): array
    {
        $names = [
            'majlis' => ['مجلس', 'مجلس الضيوف'],
            'living' => ['صالة المعيشة', 'صالة عائلية'],
            'kitchen' => ['مطبخ', 'مطبخ تحضيري'],
            'bedroom' => ['غرفة النوم الرئيسية', 'غرفة نوم 2', 'غرفة نوم 3', 'غرفة نوم 4', 'غرفة نوم 5', 'غرفة نوم 6'],
            'bathroom' => ['حمام', 'حمام 2', 'حمام 3', 'حمام 4'],
        ];
        $rooms = [];
        foreach (['majlis', 'living', 'kitchen', 'bedroom', 'bathroom'] as $type) {
            for ($i = 0; $i < $counts[$type]; $i++) {
                $weight = self::WEIGHTS[$type] * ($type === 'bedroom' && $i === 0 ? 1.2 : 1.0);
                $rooms[] = ['type' => $type, 'name' => $names[$type][$i] ?? $names[$type][0] . ' ' . ($i + 1), 'weight' => $weight];
            }
        }
        return $rooms;
    }

    /** @param array<string,array<int,array<string,mixed>>> $byType @return array<int,array<int,array<string,mixed>>> */
    private function traditionalBands(array $byType): array
    {
        $living = $byType['living'] ?? [];
        $bathrooms = $byType['bathroom'] ?? [];
        $bedrooms = $byType['bedroom'] ?? [];
        $front = array_merge($byType['majlis'] ?? [], array_slice($living, 0, 1));
        // Master bedroom in the middle band keeps every band populated with
        // sane proportions, as long as the back band keeps at least 2 rooms.
        $masterInMiddle = count($bedrooms) + count($bathrooms) >= 4;
        $middle = array_merge(
            $byType['kitchen'] ?? [],
            array_slice($bathrooms, 0, 1),
            $masterInMiddle ? array_slice($bedrooms, 0, 1) : [],
            array_slice($living, 1)
        );
        $back = array_merge(
            $masterInMiddle ? array_slice($bedrooms, 1) : $bedrooms,
            array_slice($bathrooms, 1)
        );
        return $this->cleanBands([$front, $middle, $back]);
    }

    /** @param array<string,array<int,array<string,mixed>>> $byType @return array<int,array<int,array<string,mixed>>> */
    private function openBands(array $byType): array
    {
        $living = $byType['living'] ?? [];
        $open = array_merge(array_slice($living, 0, 1), $byType['kitchen'] ?? []);
        $middle = array_merge($byType['majlis'] ?? [], array_slice($living, 1), $byType['bathroom'] ?? []);
        $private = $byType['bedroom'] ?? [];
        return $this->cleanBands([$open, $middle, $private]);
    }

    /** @param array<string,array<int,array<string,mixed>>> $byType @return array<int,array<int,array<string,mixed>>> */
    private function familyBands(array $byType): array
    {
        $bedrooms = $byType['bedroom'] ?? [];
        $bathrooms = $byType['bathroom'] ?? [];
        $living = $byType['living'] ?? [];
        $kitchens = $byType['kitchen'] ?? [];
        $half = (int) ceil(count($bedrooms) / 2);
        $left = array_merge(array_slice($bedrooms, 0, $half), array_slice($bathrooms, 0, 1));
        $center = array_merge($byType['majlis'] ?? [], array_slice($living, 0, 1));
        if (count($center) < 2) {
            // No majlis: kitchen joins the center so it is not a lone strip.
            $center = array_merge($center, array_slice($kitchens, 0, 1));
            $kitchens = array_slice($kitchens, 1);
        }
        $right = array_merge(array_slice($bedrooms, $half), $kitchens, array_slice($bathrooms, 1), array_slice($living, 1));
        return $this->cleanBands([$left, $center, $right]);
    }

    /**
     * Drops empty bands and guarantees at least two bands when possible.
     *
     * @param array<int,array<int,array<string,mixed>>> $bands
     * @return array<int,array<int,array<string,mixed>>>
     */
    private function cleanBands(array $bands): array
    {
        $bands = array_values(array_filter($bands, static fn (array $band): bool => $band !== []));
        if (count($bands) === 1 && count($bands[0]) > 1) {
            $half = (int) ceil(count($bands[0]) / 2);
            $bands = [array_slice($bands[0], 0, $half), array_slice($bands[0], $half)];
        }
        return $bands;
    }

    /**
     * Moves rooms from an overloaded band to a lighter neighbour band so no
     * band stacks many thin rooms (extreme needs counts).
     *
     * @param array<int,array<int,array<string,mixed>>> $bands
     * @return array<int,array<int,array<string,mixed>>>
     */
    private function rebalanceBands(array $bands): array
    {
        $total = array_sum(array_map('count', $bands));
        if (count($bands) < 2 || $total === 0) {
            return $bands;
        }
        $target = (int) ceil($total / count($bands)) + 1;
        $guard = 0;
        while ($guard++ < 50) {
            $moved = false;
            foreach ($bands as $i => $band) {
                if (count($band) <= $target) {
                    continue;
                }
                $neighbour = null;
                foreach ([$i - 1, $i + 1] as $j) {
                    if (isset($bands[$j]) && count($bands[$j]) < $target
                        && ($neighbour === null || count($bands[$j]) < count($bands[$neighbour]))) {
                        $neighbour = $j;
                    }
                }
                if ($neighbour !== null) {
                    $bands[$neighbour][] = array_pop($bands[$i]);
                    $moved = true;
                }
            }
            if (!$moved) {
                break;
            }
        }
        return $bands;
    }

    /**
     * Tiles the interior rectangle [0.2, width-0.2] x [0.2, depth-0.2] with
     * bands; rooms inside a band share it by sqrt(weight) so shapes stay sane.
     *
     * @param array<int,array<int,array<string,mixed>>> $bands
     * @return array<int,array{type:string,name:string,x:float,y:float,width:float,depth:float}>
     */
    private function layout(string $orientation, array $bands, float $width, float $depth): array
    {
        $x0 = self::EXTERIOR_THICKNESS;
        $y0 = self::EXTERIOR_THICKNESS;
        $innerW = $width - 2 * self::EXTERIOR_THICKNESS;
        $innerD = $depth - 2 * self::EXTERIOR_THICKNESS;
        $rows = $orientation === 'rows';

        $bandWeights = [];
        foreach ($bands as $band) {
            $bandWeights[] = array_sum(array_map(static fn (array $r): float => sqrt((float) $r['weight']), $band));
        }
        $bandSizes = $this->distribute($rows ? $innerD : $innerW, $bandWeights, 1.6);

        $rects = [];
        $bandStart = $rows ? $y0 : $x0;
        foreach ($bands as $i => $band) {
            $bandSize = $bandSizes[$i];
            $roomWeights = array_map(static fn (array $r): float => sqrt((float) $r['weight']), $band);
            $roomSizes = $this->distribute($rows ? $innerW : $innerD, $roomWeights, 1.1);
            $roomStart = $rows ? $x0 : $y0;
            foreach ($band as $j => $room) {
                $rects[] = [
                    'type' => (string) $room['type'],
                    'name' => (string) $room['name'],
                    'x' => round($rows ? $roomStart : $bandStart, 3),
                    'y' => round($rows ? $bandStart : $roomStart, 3),
                    'width' => round($rows ? $roomSizes[$j] : $bandSize, 3),
                    'depth' => round($rows ? $bandSize : $roomSizes[$j], 3),
                ];
                $roomStart += $roomSizes[$j];
            }
            $bandStart += $bandSize;
        }
        return $rects;
    }

    /**
     * Proportional split of $total with a per-item minimum (water-filling).
     *
     * @param float[] $weights @return float[]
     */
    private function distribute(float $total, array $weights, float $minEach): array
    {
        $n = count($weights);
        if ($n === 0) {
            return [];
        }
        if ($total <= $minEach * $n) {
            return array_fill(0, $n, $total / $n);
        }
        $sizes = array_fill(0, $n, 0.0);
        $remaining = $total;
        $open = array_keys($weights);
        while ($open !== []) {
            $weightSum = array_sum(array_map(static fn (int $i): float => $weights[$i], $open));
            $fixedAny = false;
            foreach ($open as $pos => $i) {
                $share = $remaining * $weights[$i] / $weightSum;
                if ($share < $minEach) {
                    $sizes[$i] = $minEach;
                    $remaining -= $minEach;
                    unset($open[$pos]);
                    $fixedAny = true;
                }
            }
            if (!$fixedAny) {
                foreach ($open as $i) {
                    $sizes[$i] = $remaining * $weights[$i] / $weightSum;
                }
                break;
            }
        }
        return array_values($sizes);
    }

    /**
     * @param array<int,array{type:string,name:string,x:float,y:float,width:float,depth:float}> $rects
     * @return array<string,mixed> schema v2 plan document
     */
    private function buildPlan(array $rects, float $width, float $depth, string $variantKey): array
    {
        $adjacencies = $this->adjacencies($rects);
        $entryIndex = $this->entryIndex($rects);
        $doorWidths = $this->doorWidths($rects, $adjacencies, $entryIndex, $variantKey);

        $walls = $this->exteriorWalls($rects, $width, $depth, $entryIndex);
        $openingSeq = $walls['opening_seq'];
        $wallList = $walls['walls'];
        $wallSeq = 0;
        foreach ($adjacencies as $adjIndex => $adj) {
            $wallSeq++;
            $openings = [];
            if (isset($doorWidths[$adjIndex])) {
                $doorWidth = $doorWidths[$adjIndex];
                $offset = max(0.05, ($adj['length'] - $doorWidth) / 2);
                $openingSeq++;
                $openings[] = [
                    'id' => 'door_' . $openingSeq, 'type' => 'door',
                    'offset' => round($offset, 3), 'width' => round($doorWidth, 3),
                    'height' => 2.1, 'sill_height' => 0.0,
                ];
            }
            $wallList[] = [
                'id' => 'wall_int_' . $wallSeq,
                'x1' => round($adj['x1'], 3), 'y1' => round($adj['y1'], 3),
                'x2' => round($adj['x2'], 3), 'y2' => round($adj['y2'], 3),
                'height' => self::FLOOR_HEIGHT, 'thickness' => self::INTERIOR_THICKNESS,
                'openings' => $openings,
            ];
        }

        $rooms = [];
        foreach ($rects as $i => $rect) {
            $rooms[] = [
                'id' => 'room_' . ($i + 1), 'name' => $rect['name'],
                'x' => $rect['x'], 'y' => $rect['y'],
                'width' => $rect['width'], 'depth' => $rect['depth'],
                'height' => self::FLOOR_HEIGHT,
            ];
        }

        return [
            'schema_version' => 2,
            'unit' => 'meter',
            'coordinate_system' => ['origin' => 'top_left', 'x_axis' => 'right', 'y_axis' => 'down'],
            'floors' => [[
                'id' => 'floor_1', 'name' => 'الطابق الأرضي',
                'elevation' => 0.0, 'height' => self::FLOOR_HEIGHT,
                'walls' => $wallList,
                'rooms' => $rooms,
                'furniture' => $this->furniture($rects),
            ]],
            'dimensions' => [
                ['id' => 'dim_width', 'x1' => 0.0, 'y1' => -0.6, 'x2' => $width, 'y2' => -0.6, 'label' => $this->fmt($width) . ' م'],
                ['id' => 'dim_depth', 'x1' => -0.6, 'y1' => 0.0, 'x2' => -0.6, 'y2' => $depth, 'label' => $this->fmt($depth) . ' م'],
            ],
        ];
    }

    /** Index of the room holding the main entrance (majlis first, else living). @param array<int,array<string,mixed>> $rects */
    private function entryIndex(array $rects): int
    {
        foreach (['majlis', 'living'] as $type) {
            foreach ($rects as $i => $rect) {
                if ($rect['type'] === $type && $rect['y'] <= self::EXTERIOR_THICKNESS + 0.01) {
                    return $i;
                }
            }
        }
        foreach (['majlis', 'living'] as $type) {
            foreach ($rects as $i => $rect) {
                if ($rect['type'] === $type) {
                    return $i;
                }
            }
        }
        return 0;
    }

    /**
     * Shared-edge segments between tiled rooms.
     *
     * @param array<int,array<string,mixed>> $rects
     * @return array<int,array{a:int,b:int,x1:float,y1:float,x2:float,y2:float,length:float}>
     */
    private function adjacencies(array $rects): array
    {
        $out = [];
        $eps = 0.01;
        $n = count($rects);
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $a = $rects[$i];
                $b = $rects[$j];
                // Vertical shared edge.
                $sharedX = null;
                if (abs(($a['x'] + $a['width']) - $b['x']) < $eps) {
                    $sharedX = $b['x'];
                } elseif (abs(($b['x'] + $b['width']) - $a['x']) < $eps) {
                    $sharedX = $a['x'];
                }
                if ($sharedX !== null) {
                    $start = max($a['y'], $b['y']);
                    $end = min($a['y'] + $a['depth'], $b['y'] + $b['depth']);
                    if ($end - $start > 0.3) {
                        $out[] = ['a' => $i, 'b' => $j, 'x1' => $sharedX, 'y1' => $start, 'x2' => $sharedX, 'y2' => $end, 'length' => $end - $start];
                        continue;
                    }
                }
                // Horizontal shared edge.
                $sharedY = null;
                if (abs(($a['y'] + $a['depth']) - $b['y']) < $eps) {
                    $sharedY = $b['y'];
                } elseif (abs(($b['y'] + $b['depth']) - $a['y']) < $eps) {
                    $sharedY = $a['y'];
                }
                if ($sharedY !== null) {
                    $start = max($a['x'], $b['x']);
                    $end = min($a['x'] + $a['width'], $b['x'] + $b['width']);
                    if ($end - $start > 0.3) {
                        $out[] = ['a' => $i, 'b' => $j, 'x1' => $start, 'y1' => $sharedY, 'x2' => $end, 'y2' => $sharedY, 'length' => $end - $start];
                    }
                }
            }
        }
        return $out;
    }

    /**
     * Chooses door widths per adjacency index via a spanning tree from the
     * entry room, so every room is reachable through doors.
     *
     * @param array<int,array<string,mixed>> $rects
     * @param array<int,array<string,mixed>> $adjacencies
     * @return array<int,float> adjacency index => door width
     */
    private function doorWidths(array $rects, array $adjacencies, int $entryIndex, string $variantKey): array
    {
        $priority = ['living' => 0, 'majlis' => 0, 'kitchen' => 1, 'bedroom' => 2, 'bathroom' => 3];
        $neighbors = [];
        foreach ($adjacencies as $index => $adj) {
            $neighbors[$adj['a']][] = [$adj['b'], $index];
            $neighbors[$adj['b']][] = [$adj['a'], $index];
        }

        $visited = [$entryIndex => true];
        $doors = [];
        $queue = [[0, $priority[$rects[$entryIndex]['type']] ?? 2, $entryIndex, -1]];
        while ($queue !== []) {
            usort($queue, static fn (array $x, array $y): int => [$x[0], $x[1], $x[2]] <=> [$y[0], $y[1], $y[2]]);
            [$depth, , $room, $viaAdj] = array_shift($queue);
            if ($viaAdj >= 0 && !isset($doors[$viaAdj])) {
                $width = $this->doorWidthFor($rects, $adjacencies[$viaAdj], $variantKey);
                if ($width !== null) {
                    $doors[$viaAdj] = $width;
                }
            }
            $edges = $neighbors[$room] ?? [];
            // Prefer long shared edges so tree doors actually fit on them.
            usort($edges, fn (array $x, array $y): int => $adjacencies[$y[1]]['length'] <=> $adjacencies[$x[1]]['length']);
            foreach ($edges as [$next, $adjIndex]) {
                if (!isset($visited[$next])) {
                    $visited[$next] = true;
                    $queue[] = [$depth + 1, $priority[$rects[$next]['type']] ?? 2, $next, $adjIndex];
                }
            }
        }

        // A tree edge can be too short for a door, leaving a component of
        // rooms unreachable. Merge components with a door on the longest
        // shared edge that crosses between them until all rooms connect.
        $guard = 0;
        while ($guard++ < 50) {
            $component = $this->doorComponent($rects, $adjacencies, $doors, $entryIndex);
            if (count($component) === count($rects)) {
                break;
            }
            $best = null;
            foreach ($adjacencies as $adjIndex => $adj) {
                $crosses = isset($component[$adj['a']]) !== isset($component[$adj['b']]);
                if ($crosses && $adj['length'] >= 0.8
                    && ($best === null || $adj['length'] > $adjacencies[$best]['length'])) {
                    $best = $adjIndex;
                }
            }
            if ($best === null) {
                break;
            }
            $doors[$best] = min(0.9, $adjacencies[$best]['length'] - 0.15);
        }
        return $doors;
    }

    /**
     * Rooms reachable from the entry room through door openings.
     *
     * @param array<int,array<string,mixed>> $rects
     * @param array<int,array<string,mixed>> $adjacencies
     * @param array<int,float> $doors
     * @return array<int,bool>
     */
    private function doorComponent(array $rects, array $adjacencies, array $doors, int $entryIndex): array
    {
        $seen = [$entryIndex => true];
        $queue = [$entryIndex];
        while ($queue !== []) {
            $room = array_shift($queue);
            foreach (array_keys($doors) as $adjIndex) {
                $adj = $adjacencies[$adjIndex];
                $next = $adj['a'] === $room ? $adj['b'] : ($adj['b'] === $room ? $adj['a'] : null);
                if ($next !== null && !isset($seen[$next])) {
                    $seen[$next] = true;
                    $queue[] = $next;
                }
            }
        }
        return $seen;
    }

    /** @param array<int,array<string,mixed>> $rects @param array<string,mixed> $adj */
    private function doorWidthFor(array $rects, array $adj, string $variantKey): ?float
    {
        $types = [$rects[$adj['a']]['type'], $rects[$adj['b']]['type']];
        sort($types);
        $width = 0.9;
        if (in_array('bathroom', $types, true)) {
            $width = 0.8;
        } elseif ($variantKey === 'open' && $types === ['kitchen', 'living']) {
            $width = 1.4;
        } elseif (in_array('majlis', $types, true)) {
            $width = 1.0;
        }
        $width = min($width, $adj['length'] - 0.15);
        return $width >= 0.6 ? $width : null;
    }

    /**
     * Four perimeter walls with the main door and per-room windows.
     *
     * @param array<int,array<string,mixed>> $rects
     * @return array{walls:array<int,array<string,mixed>>,opening_seq:int}
     */
    private function exteriorWalls(array $rects, float $width, float $depth, int $entryIndex): array
    {
        // side => [x1,y1,x2,y2, wall length]
        $sides = [
            'front' => [0.0, 0.0, $width, 0.0, $width],
            'right' => [$width, 0.0, $width, $depth, $depth],
            'back' => [$width, $depth, 0.0, $depth, $width],
            'left' => [0.0, $depth, 0.0, 0.0, $depth],
        ];
        $openings = ['front' => [], 'right' => [], 'back' => [], 'left' => []];
        $seq = 0;

        // Main entrance door on the front wall, inside the entry room span.
        $entry = $rects[$entryIndex];
        $doorWidth = $entry['type'] === 'majlis' ? 1.1 : 1.0;
        $doorOffset = max(0.1, min($entry['x'] + 0.25, $width - $doorWidth - 0.1));
        $seq++;
        $openings['front'][] = [
            'id' => 'door_' . $seq, 'type' => 'door', 'offset' => round($doorOffset, 3),
            'width' => $doorWidth, 'height' => 2.1, 'sill_height' => 0.0,
        ];

        foreach ($rects as $rect) {
            $touches = [
                'front' => $rect['y'] <= self::EXTERIOR_THICKNESS + 0.01,
                'back' => $rect['y'] + $rect['depth'] >= $depth - self::EXTERIOR_THICKNESS - 0.01,
                'left' => $rect['x'] <= self::EXTERIOR_THICKNESS + 0.01,
                'right' => $rect['x'] + $rect['width'] >= $width - self::EXTERIOR_THICKNESS - 0.01,
            ];
            foreach ($touches as $side => $touching) {
                if (!$touching) {
                    continue;
                }
                $spanStart = $side === 'front' || $side === 'back' ? $rect['x'] : $rect['y'];
                $span = $side === 'front' || $side === 'back' ? $rect['width'] : $rect['depth'];
                if ($span < 1.5) {
                    continue;
                }
                $isBathroom = $rect['type'] === 'bathroom';
                $winWidth = min($isBathroom ? 0.8 : 1.5, $span - 0.7);
                if ($winWidth < 0.5) {
                    continue;
                }
                $center = $spanStart + $span / 2;
                // Offset measured from the wall start point along its direction.
                $offset = match ($side) {
                    'front' => $center - $winWidth / 2,
                    'right' => $center - $winWidth / 2,
                    'back' => $width - ($center + $winWidth / 2),
                    'left' => $depth - ($center + $winWidth / 2),
                };
                $seq++;
                $openings[$side][] = [
                    'id' => 'window_' . $seq, 'type' => 'window', 'offset' => round(max(0.05, $offset), 3),
                    'width' => round($winWidth, 3),
                    'height' => $isBathroom ? 0.8 : 1.2,
                    'sill_height' => $isBathroom ? 1.4 : 0.9,
                ];
            }
        }

        $walls = [];
        foreach ($sides as $side => [$x1, $y1, $x2, $y2, $length]) {
            $list = $openings[$side];
            // Doors first, then windows that do not overlap anything kept.
            usort($list, static fn (array $a, array $b): int => [$a['type'] === 'door' ? 0 : 1, $a['offset']] <=> [$b['type'] === 'door' ? 0 : 1, $b['offset']]);
            $kept = [];
            foreach ($list as $opening) {
                if ($opening['offset'] + $opening['width'] > $length - 0.02) {
                    continue;
                }
                $overlaps = false;
                foreach ($kept as $other) {
                    if ($opening['offset'] < $other['offset'] + $other['width'] + 0.05
                        && $opening['offset'] + $opening['width'] > $other['offset'] - 0.05) {
                        $overlaps = true;
                        break;
                    }
                }
                if (!$overlaps) {
                    $kept[] = $opening;
                }
            }
            usort($kept, static fn (array $a, array $b): int => $a['offset'] <=> $b['offset']);
            $walls[] = [
                'id' => 'wall_ext_' . $side,
                'x1' => $x1, 'y1' => $y1, 'x2' => $x2, 'y2' => $y2,
                'height' => self::FLOOR_HEIGHT, 'thickness' => self::EXTERIOR_THICKNESS,
                'openings' => $kept,
            ];
        }
        return ['walls' => $walls, 'opening_seq' => $seq];
    }

    /**
     * Basic furniture per room, always inside the room rectangle.
     *
     * @param array<int,array<string,mixed>> $rects
     * @return array<int,array<string,mixed>>
     */
    private function furniture(array $rects): array
    {
        $out = [];
        $seq = 0;
        $add = function (array $rect, string $type, string $label, float $dx, float $dy, float $w, float $d) use (&$out, &$seq): void {
            $w = min($w, $rect['width'] - 0.3);
            $d = min($d, $rect['depth'] - 0.3);
            if ($w < 0.4 || $d < 0.4) {
                return;
            }
            $x = max($rect['x'] + 0.15, min($rect['x'] + $dx, $rect['x'] + $rect['width'] - $w - 0.15));
            $y = max($rect['y'] + 0.15, min($rect['y'] + $dy, $rect['y'] + $rect['depth'] - $d - 0.15));
            $seq++;
            $out[] = [
                'id' => 'furn_' . $seq, 'type' => $type,
                'x' => round($x, 3), 'y' => round($y, 3),
                'width' => round($w, 3), 'depth' => round($d, 3),
                'rotation' => 0.0, 'locked' => false, 'label' => $label,
            ];
        };

        foreach ($rects as $rect) {
            switch ($rect['type']) {
                case 'bedroom':
                    $add($rect, 'bed', 'سرير', 0.2, 0.2, $rect['width'] >= 2.6 ? 1.6 : 1.2, 2.0);
                    $add($rect, 'wardrobe', 'خزانة ملابس', $rect['width'] - 0.8, 0.2, 0.6, 1.8);
                    if ($rect['depth'] > 2.8) {
                        $add($rect, 'table', 'طاولة جانبية', 0.2, $rect['depth'] - 0.75, 0.9, 0.5);
                    }
                    break;
                case 'majlis':
                case 'living':
                    $add($rect, 'sofa', 'كنبة رئيسية', 0.3, 0.2, 2.4, 0.9);
                    $add($rect, 'table', 'طاولة وسط', $rect['width'] / 2 - 0.6, $rect['depth'] / 2 - 0.3, 1.2, 0.6);
                    if ($rect['depth'] > 3.4) {
                        $add($rect, 'sofa', 'كنبة ثانية', 0.3, $rect['depth'] - 1.1, 2.0, 0.9);
                    }
                    break;
                case 'kitchen':
                    $add($rect, 'kitchen_counter', 'وحدة مطبخ', 0.2, 0.15, 3.0, 0.6);
                    if ($rect['depth'] > 2.6 && $rect['width'] > 2.2) {
                        $add($rect, 'table', 'طاولة طعام', $rect['width'] / 2 - 0.55, $rect['depth'] - 1.1, 1.1, 0.7);
                    }
                    break;
                case 'bathroom':
                    $add($rect, 'bathroom_fixture', 'مغسلة ومرحاض', 0.15, 0.15, 1.5, 0.6);
                    if ($rect['depth'] > 2.2) {
                        $add($rect, 'bathroom_fixture', 'دش', $rect['width'] - 1.05, $rect['depth'] - 1.05, 0.9, 0.9);
                    }
                    break;
            }
        }
        return $out;
    }

    private function fmt(float $value): string
    {
        $formatted = number_format($value, 2, '.', '');
        return rtrim(rtrim($formatted, '0'), '.');
    }
}
