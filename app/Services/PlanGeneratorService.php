<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Deterministic floor-plan suggestion generator (plan schema v2 + furniture,
 * plus builder v3 multi-floor plans via generateBuilderPlan()).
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
        'bedroom' => 14.0, 'children' => 12.0, 'bathroom' => 5.0,
        'office' => 10.0, 'storage' => 6.0, 'hall' => 8.0, 'stair' => 7.0,
        'laundry' => 5.0, 'balcony' => 6.0, 'other' => 9.0,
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
     * Builder v3 «ابنِ بيتك»: one complete multi-floor plan (schema v3) inside
     * the building footprint exactly. Ground floor: majlis/living/kitchen/
     * bathroom + a guest bedroom when the needs allow; upper floors: bedrooms
     * (one children room when there are enough), bathrooms and a family
     * living room. Rooms carry their type, walls/doors/exterior windows are
     * derived from the rooms, basic furniture carries catalog_key + room_id,
     * and the stair is a fixed strip in the same place on every floor.
     *
     * @param array<string,mixed> $project project row (land/building dimensions)
     * @param array<string,mixed> $needs   project_needs row
     * @return array<string,mixed> schema v3 plan document
     */
    public function generateBuilderPlan(array $project, array $needs, int $floors): array
    {
        $floors = max(1, min(5, $floors));
        [$width, $depth] = $this->buildingDimensions($project);
        $specsPerFloor = $this->builderFloorSpecs($needs, $floors, ($width - 0.4) * ($depth - 0.4));
        $floorNames = ['الطابق الأرضي', 'الطابق الأول', 'الطابق الثاني', 'الطابق الثالث', 'الطابق الرابع'];

        $outFloors = [];
        foreach ($specsPerFloor as $i => $specs) {
            $orientation = $width >= $depth ? 'rows' : 'cols';
            $bands = $this->builderBands($specs);
            if ($floors > 1) {
                // Fixed stair strip on the right side, identical on every
                // floor; rooms tile the remaining interior rectangle.
                $stairWidth = 1.2;
                $roomsInnerW = $width - 2 * self::EXTERIOR_THICKNESS - $stairWidth;
                if ($roomsInnerW >= 4.0) {
                    $rects = $this->layout($orientation, $bands, $width, $depth, [
                        self::EXTERIOR_THICKNESS, self::EXTERIOR_THICKNESS,
                        $roomsInnerW, $depth - 2 * self::EXTERIOR_THICKNESS,
                    ]);
                    $rects[] = [
                        'type' => 'stair', 'name' => 'الدرج',
                        'x' => round(self::EXTERIOR_THICKNESS + $roomsInnerW, 3),
                        'y' => self::EXTERIOR_THICKNESS,
                        'width' => $stairWidth,
                        'depth' => round($depth - 2 * self::EXTERIOR_THICKNESS, 3),
                    ];
                } else {
                    // Too narrow for a reserved strip: stair joins the bands.
                    $bands[] = [['type' => 'stair', 'name' => 'الدرج', 'weight' => self::WEIGHTS['stair']]];
                    $rects = $this->layout($orientation, $this->rebalanceBands($bands), $width, $depth);
                }
            } else {
                $rects = $this->layout($orientation, $bands, $width, $depth);
            }
            $outFloors[] = $this->buildFloor(
                $rects,
                $width,
                $depth,
                'builder',
                'f' . ($i + 1) . '_',
                'floor_' . ($i + 1),
                $floorNames[$i] ?? ('طابق ' . ($i + 1)),
                $i * self::FLOOR_HEIGHT,
                $i === 0,
                true
            );
        }

        return [
            'schema_version' => 3,
            'unit' => 'meter',
            'coordinate_system' => ['origin' => 'top_left', 'x_axis' => 'right', 'y_axis' => 'down'],
            'floors' => $outFloors,
            'dimensions' => $this->planDimensions($width, $depth),
        ];
    }

    /**
     * Room specs per floor for the builder, from the needs counts. Counts are
     * clamped to sane limits and each floor is capped by footprint area so
     * rooms stay usable; the guest bedroom exists only when at least two
     * bedrooms are needed (a single bedroom goes upstairs, or on the only
     * floor). Bathrooms are distributed, never invented beyond the needs.
     *
     * @param array<string,mixed> $needs
     * @return array<int,array<int,array{type:string,name:string,weight:float}>>
     */
    private function builderFloorSpecs(array $needs, int $floors, float $interiorArea): array
    {
        $bedrooms = max(1, min(8, (int) ($needs['bedrooms'] ?? 3)));
        $majlis = max(0, min(2, (int) ($needs['majlis'] ?? 1)));
        $living = max(0, min(2, (int) ($needs['living_rooms'] ?? 1)));
        $kitchens = max(1, min(2, (int) ($needs['kitchens'] ?? 1)));
        $bathrooms = max(1, min(6, (int) ($needs['bathrooms'] ?? 2)));
        if ($majlis === 0 && $living === 0) {
            $living = 1;
        }
        $spec = static fn (string $type, string $name): array => [
            'type' => $type, 'name' => $name, 'weight' => self::WEIGHTS[$type] ?? 10.0,
        ];
        $bedroomName = static fn (int $n): string => $n === 1 ? 'غرفة النوم الرئيسية' : 'غرفة نوم ' . $n;

        if ($floors === 1) {
            $specs = [];
            for ($i = 0; $i < $majlis; $i++) {
                $specs[] = $spec('majlis', $i === 0 ? 'مجلس' : 'مجلس الضيوف');
            }
            for ($i = 0; $i < $living; $i++) {
                $specs[] = $spec('living', $i === 0 ? 'صالة المعيشة' : 'صالة عائلية');
            }
            for ($i = 0; $i < $kitchens; $i++) {
                $specs[] = $spec('kitchen', $i === 0 ? 'مطبخ' : 'مطبخ تحضيري');
            }
            for ($i = 1; $i <= $bedrooms; $i++) {
                $isChildren = $bedrooms >= 3 && $i === $bedrooms;
                $specs[] = $spec($isChildren ? 'children' : 'bedroom', $isChildren ? 'غرفة أطفال' : $bedroomName($i));
            }
            for ($i = 0; $i < $bathrooms; $i++) {
                $specs[] = $spec('bathroom', $i === 0 ? 'حمام' : 'حمام ' . ($i + 1));
            }
            return [$this->capFloorSpecs($specs, $interiorArea)];
        }

        $ground = [];
        for ($i = 0; $i < $majlis; $i++) {
            $ground[] = $spec('majlis', $i === 0 ? 'مجلس' : 'مجلس الضيوف');
        }
        $ground[] = $spec('living', 'صالة المعيشة');
        $ground[] = $spec('kitchen', 'مطبخ');
        $ground[] = $spec('bathroom', 'حمام');
        $guestBedroom = $bedrooms >= 2;
        if ($guestBedroom) {
            $ground[] = $spec('bedroom', 'غرفة ضيوف');
        }

        $remainingBedrooms = $bedrooms - ($guestBedroom ? 1 : 0);
        $remainingBathrooms = $bathrooms - 1;
        $upperCount = $floors - 1;
        $bedroomSeq = $guestBedroom ? 1 : 0; // guest counts as bedroom #1 for naming
        $bathroomSeq = 1;

        $perFloor = [$this->capFloorSpecs($ground, $interiorArea)];
        $masterNamed = false;
        for ($floor = 0; $floor < $upperCount; $floor++) {
            $specs = [$spec('living', 'صالة عائلية')];
            $chunk = (int) ceil($remainingBedrooms / max(1, $upperCount - $floor));
            $chunk = max(0, min($chunk, $remainingBedrooms));
            for ($i = 0; $i < $chunk; $i++) {
                $bedroomSeq++;
                $isLastBedroom = $remainingBedrooms - $i === 1;
                $isChildren = $bedrooms >= 3 && $isLastBedroom && $floor === $upperCount - 1;
                // The first upstairs bedroom is the master, even when a guest
                // bedroom already exists downstairs.
                $isMaster = !$masterNamed && !$isChildren;
                $masterNamed = $masterNamed || $isMaster;
                $specs[] = $spec(
                    $isChildren ? 'children' : 'bedroom',
                    $isChildren ? 'غرفة أطفال' : ($isMaster ? 'غرفة النوم الرئيسية' : $bedroomName($bedroomSeq))
                );
            }
            $remainingBedrooms -= $chunk;
            if ($remainingBathrooms > 0) {
                $bathroomSeq++;
                $specs[] = $spec('bathroom', 'حمام ' . $bathroomSeq);
                $remainingBathrooms--;
            }
            $perFloor[] = $this->capFloorSpecs($specs, $interiorArea);
        }
        return $perFloor;
    }

    /**
     * Caps rooms per floor by footprint area (drops trailing non-essential
     * rooms first) so a small footprint never yields sliver rooms.
     *
     * @param array<int,array{type:string,name:string,weight:float}> $specs
     * @return array<int,array{type:string,name:string,weight:float}>
     */
    private function capFloorSpecs(array $specs, float $interiorArea): array
    {
        $maxRooms = max(4, (int) floor($interiorArea / 6.0));
        while (count($specs) > $maxRooms && count($specs) > 3) {
            $removed = false;
            for ($i = count($specs) - 1; $i >= 0; $i--) {
                if (!in_array($specs[$i]['type'], ['kitchen', 'bathroom', 'majlis', 'living'], true)) {
                    array_splice($specs, $i, 1);
                    $removed = true;
                    break;
                }
            }
            if (!$removed) {
                break;
            }
        }
        return $specs;
    }

    /**
     * Sequential balanced bands of at most 3 rooms (front rooms first).
     *
     * @param array<int,array{type:string,name:string,weight:float}> $specs
     * @return array<int,array<int,array{type:string,name:string,weight:float}>>
     */
    private function builderBands(array $specs): array
    {
        $bandCount = max(1, (int) ceil(count($specs) / 3));
        $bands = [];
        $offset = 0;
        for ($i = 0; $i < $bandCount; $i++) {
            // Front bands stay smaller (majlis/living) so band depths balance;
            // the max(…, remaining-3×bandsLeft) guard keeps bands ≤3 rooms.
            $remaining = count($specs) - $offset;
            $size = max(1, intdiv($remaining, $bandCount - $i), $remaining - 3 * ($bandCount - $i - 1));
            $bands[] = array_slice($specs, $offset, $size);
            $offset += $size;
        }
        return $this->cleanBands($bands);
    }

    /**
     * Basic builder furniture per room with catalog_key (market catalog) and
     * room_id, always inside the room rectangle. Priced keys match
     * MarketPriceService::furnitureCatalog(); unpriced pieces (coffee table,
     * wardrobe, kitchen counter, bathroom fixture, desk, tv unit) carry
     * their catalog key too and are reported unpriced by FinalPriceService.
     *
     * @param array<int,array{type:string,name:string,x:float,y:float,width:float,depth:float}> $rects
     * @return array<int,array<string,mixed>>
     */
    private function builderFurniture(array $rects, string $idPrefix): array
    {
        $out = [];
        $seq = 0;
        $rugPlaced = false;
        $add = function (array $rect, int $roomIndex, string $type, ?string $catalogKey, string $label, float $dx, float $dy, float $w, float $d) use (&$out, &$seq, $idPrefix): void {
            $w = min($w, $rect['width'] - 0.3);
            $d = min($d, $rect['depth'] - 0.3);
            if ($w < 0.4 || $d < 0.4) {
                return;
            }
            $x = max($rect['x'] + 0.15, min($rect['x'] + $dx, $rect['x'] + $rect['width'] - $w - 0.15));
            $y = max($rect['y'] + 0.15, min($rect['y'] + $dy, $rect['y'] + $rect['depth'] - $d - 0.15));
            $seq++;
            $item = [
                'id' => $idPrefix . 'furn_' . $seq, 'type' => $type,
                'x' => round($x, 3), 'y' => round($y, 3),
                'width' => round($w, 3), 'depth' => round($d, 3),
                'rotation' => 0.0, 'locked' => false, 'label' => $label,
                'room_id' => $idPrefix . 'room_' . ($roomIndex + 1),
            ];
            if ($catalogKey !== null) {
                $item['catalog_key'] = $catalogKey;
            }
            $out[] = $item;
        };

        foreach ($rects as $i => $rect) {
            switch ($rect['type']) {
                case 'majlis':
                case 'living':
                    $add($rect, $i, 'sofa', 'sofa_3', 'كنبة ثلاثية', 0.3, 0.2, 2.2, 0.9);
                    $add($rect, $i, 'table', 'coffee_table', 'طاولة قهوة', $rect['width'] / 2 - 0.6, $rect['depth'] / 2 - 0.3, 1.2, 0.6);
                    if (!$rugPlaced) {
                        $add($rect, $i, 'rug', 'rug', 'سجادة', $rect['width'] / 2 - 1.15, $rect['depth'] / 2 - 0.8, 2.3, 1.6);
                        $rugPlaced = true;
                    }
                    if ($rect['type'] === 'living') {
                        $add($rect, $i, 'tv_unit', 'tv_unit', 'وحدة تلفاز', 0.3, $rect['depth'] - 0.6, 1.8, 0.45);
                    }
                    break;
                case 'bedroom':
                    $isMaster = str_contains($rect['name'], 'الرئيسية');
                    $add($rect, $i, 'bed', $isMaster ? 'bedroom_set' : 'bed_single', $isMaster ? 'غرفة نوم متكاملة' : 'سرير', 0.2, 0.2, $isMaster ? 1.8 : 1.0, $isMaster ? 2.1 : 2.0);
                    if ($rect['width'] > 2.4) {
                        $add($rect, $i, 'wardrobe', 'wardrobe', 'خزانة ملابس', $rect['width'] - 2.0, 0.2, 1.8, 0.6);
                    }
                    break;
                case 'children':
                    $add($rect, $i, 'bed', 'bed_single', 'سرير', 0.2, 0.2, 1.0, 2.0);
                    $add($rect, $i, 'desk', 'desk', 'مكتب', $rect['width'] - 1.4, 0.2, 1.2, 0.6);
                    break;
                case 'kitchen':
                    $add($rect, $i, 'kitchen_counter', 'kitchen_counter', 'كاونتر مطبخ', 0.2, 0.15, 3.0, 0.6);
                    break;
                case 'bathroom':
                case 'laundry':
                    $add($rect, $i, 'bathroom_fixture', 'bathroom_fixture', 'تجهيز حمام', 0.15, 0.15, 1.5, 0.6);
                    break;
                case 'office':
                    $add($rect, $i, 'desk', 'desk', 'مكتب', 0.2, 0.2, 1.2, 0.6);
                    $add($rect, $i, 'armchair', 'armchair', 'كرسي مفرد', $rect['width'] - 1.1, 0.2, 0.9, 0.9);
                    break;
                case 'storage':
                    $add($rect, $i, 'wardrobe', 'wardrobe', 'خزانة', 0.15, 0.15, 1.8, 0.6);
                    break;
                case 'stair':
                    $add($rect, $i, 'stair', null, 'الدرج', 0.15, 0.15, 0.9, min(3.6, $rect['depth'] - 0.3));
                    break;
            }
        }
        return $out;
    }

    /**
     * Building footprint, in priority order (builder v3 fix — the old code
     * ignored building_area whenever land dimensions existed, producing a
     * plan bigger than the recorded building area):
     *  1. explicit building_length/building_width (migration 010 columns),
     *     capped to the land itself when land dimensions are known;
     *  2. building_area with the land aspect ratio, constrained inside the
     *     land minus setback on every side;
     *  3. land minus setback; 4. building_area at a declared 1.2 ratio;
     *  5. a declared 12x10 m default. The plan never exceeds the footprint.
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
        $buildingArea = (float) ($project['building_area'] ?? 0);
        $hasLand = $landLength > 0 && $landWidth > 0;

        if ($buildingLength > 0 && $buildingWidth > 0) {
            $width = $buildingLength;
            $depth = $buildingWidth;
            $notes[] = 'أبعاد المبنى من أبعاد البناء الصريحة المسجلة في المشروع (' . $this->fmt($width) . ' × ' . $this->fmt($depth) . ' م).';
            if ($hasLand && ($width > $landLength || $depth > $landWidth)) {
                $width = min($width, $landLength);
                $depth = min($depth, $landWidth);
                $notes[] = 'قُيّدت بصمة المبنى داخل أبعاد الأرض (' . $this->fmt($landLength) . ' × ' . $this->fmt($landWidth) . ' م) لأنها تجاوزتها.';
            }
        } elseif ($buildingArea > 0 && $hasLand) {
            $ratio = $landLength / $landWidth;
            $width = sqrt($buildingArea * $ratio);
            $depth = $buildingArea / $width;
            $capWidth = max(5.0, $landLength - 2 * self::SETBACK);
            $capDepth = max(5.0, $landWidth - 2 * self::SETBACK);
            $scale = min(1.0, $capWidth / $width, $capDepth / $depth);
            if ($scale < 1.0) {
                $width *= $scale;
                $depth *= $scale;
                $notes[] = 'مساحة البناء المسجلة (' . $this->fmt($buildingArea) . ' م²) أكبر مما تتسع له الأرض بعد ارتداد '
                    . $this->fmt(self::SETBACK) . ' م، فقُلّصت البصمة إلى ' . $this->fmt($width * $depth) . ' م² داخل الأرض.';
            } else {
                $notes[] = 'اشتُقت بصمة المبنى (' . $this->fmt($width) . ' × ' . $this->fmt($depth) . ' م) من مساحة البناء المسجلة ('
                    . $this->fmt($buildingArea) . ' م²) بنسبة أبعاد الأرض، داخل الأرض ناقص الارتداد.';
            }
        } elseif ($hasLand) {
            $width = $landLength - 2 * self::SETBACK;
            $depth = $landWidth - 2 * self::SETBACK;
            $notes[] = 'أبعاد المبنى من أبعاد الأرض (' . $this->fmt($landLength) . ' × ' . $this->fmt($landWidth)
                . ' م) بعد ارتداد ' . $this->fmt(self::SETBACK) . ' م من كل جهة.';
            if ($width < 5.0 || $depth < 5.0) {
                $notes[] = 'الأرض ضيقة، فقلّص الارتداد فعلياً حتى لا يقل بُعد المبنى عن 5 م؛ راجع اشتراطات الارتداد المحلية قبل التنفيذ.';
            }
            $width = max(5.0, $width);
            $depth = max(5.0, $depth);
        } elseif ($buildingArea > 0) {
            $width = sqrt($buildingArea * 1.2);
            $depth = $buildingArea / $width;
            $notes[] = 'اشتُقت أبعاد المبنى من مساحة البناء المسجلة (' . $this->fmt($buildingArea) . ' م²) بنسبة طول إلى عرض تقريبية، لعدم تسجيل أبعاد الأرض.';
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
     * $inner optionally overrides [x0, y0, innerW, innerD] (builder v3 tiles
     * beside a fixed stair strip instead of the whole footprint).
     *
     * @param array<int,array<int,array<string,mixed>>> $bands
     * @param array{0:float,1:float,2:float,3:float}|null $inner
     * @return array<int,array{type:string,name:string,x:float,y:float,width:float,depth:float}>
     */
    private function layout(string $orientation, array $bands, float $width, float $depth, ?array $inner = null): array
    {
        [$x0, $y0, $innerW, $innerD] = $inner ?? [
            self::EXTERIOR_THICKNESS, self::EXTERIOR_THICKNESS,
            $width - 2 * self::EXTERIOR_THICKNESS, $depth - 2 * self::EXTERIOR_THICKNESS,
        ];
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
     * @return array<string,mixed> schema v2 plan document (single floor)
     */
    private function buildPlan(array $rects, float $width, float $depth, string $variantKey): array
    {
        return [
            'schema_version' => 2,
            'unit' => 'meter',
            'coordinate_system' => ['origin' => 'top_left', 'x_axis' => 'right', 'y_axis' => 'down'],
            'floors' => [$this->buildFloor($rects, $width, $depth, $variantKey)],
            'dimensions' => $this->planDimensions($width, $depth),
        ];
    }

    /** @return array<int,array<string,mixed>> */
    private function planDimensions(float $width, float $depth): array
    {
        return [
            ['id' => 'dim_width', 'x1' => 0.0, 'y1' => -0.6, 'x2' => $width, 'y2' => -0.6, 'label' => $this->fmt($width) . ' م'],
            ['id' => 'dim_depth', 'x1' => -0.6, 'y1' => 0.0, 'x2' => -0.6, 'y2' => $depth, 'label' => $this->fmt($depth) . ' م'],
        ];
    }

    /**
     * One floor from tiled room rects: walls derived from the rooms (doors on
     * shared edges via spanning tree, windows on exterior walls), rooms with
     * their type, and basic furniture. $idPrefix keeps ids unique across the
     * floors of a builder plan; $builderFurniture adds catalog_key/room_id.
     *
     * @param array<int,array{type:string,name:string,x:float,y:float,width:float,depth:float}> $rects
     * @return array<string,mixed>
     */
    private function buildFloor(
        array $rects,
        float $width,
        float $depth,
        string $variantKey,
        string $idPrefix = '',
        string $floorId = 'floor_1',
        string $floorName = 'الطابق الأرضي',
        float $elevation = 0.0,
        bool $withEntrance = true,
        bool $builderFurniture = false
    ): array {
        $adjacencies = $this->adjacencies($rects);
        $entryIndex = $this->entryIndex($rects);
        $doorWidths = $this->doorWidths($rects, $adjacencies, $entryIndex, $variantKey);

        $walls = $this->exteriorWalls($rects, $width, $depth, $entryIndex, $withEntrance, $idPrefix);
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
                    'id' => $idPrefix . 'door_' . $openingSeq, 'type' => 'door',
                    'offset' => round($offset, 3), 'width' => round($doorWidth, 3),
                    'height' => 2.1, 'sill_height' => 0.0,
                ];
            }
            $wallList[] = [
                'id' => $idPrefix . 'wall_int_' . $wallSeq,
                'x1' => round($adj['x1'], 3), 'y1' => round($adj['y1'], 3),
                'x2' => round($adj['x2'], 3), 'y2' => round($adj['y2'], 3),
                'height' => self::FLOOR_HEIGHT, 'thickness' => self::INTERIOR_THICKNESS,
                'openings' => $openings,
            ];
        }

        $rooms = [];
        foreach ($rects as $i => $rect) {
            $rooms[] = [
                'id' => $idPrefix . 'room_' . ($i + 1), 'name' => $rect['name'],
                'type' => $rect['type'],
                'x' => $rect['x'], 'y' => $rect['y'],
                'width' => $rect['width'], 'depth' => $rect['depth'],
                'height' => self::FLOOR_HEIGHT,
            ];
        }

        return [
            'id' => $floorId, 'name' => $floorName,
            'elevation' => $elevation, 'height' => self::FLOOR_HEIGHT,
            'walls' => $wallList,
            'rooms' => $rooms,
            'furniture' => $builderFurniture
                ? $this->builderFurniture($rects, $idPrefix)
                : $this->furniture($rects, $idPrefix),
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
        $priority = ['living' => 0, 'majlis' => 0, 'hall' => 0, 'stair' => 1, 'kitchen' => 1, 'bedroom' => 2, 'children' => 2, 'office' => 2, 'bathroom' => 3, 'laundry' => 3, 'storage' => 3, 'balcony' => 3];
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
    private function exteriorWalls(array $rects, float $width, float $depth, int $entryIndex, bool $withEntrance = true, string $idPrefix = ''): array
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

        // Main entrance door on the front wall, inside the entry room span
        // (ground floor only; upper builder floors are reached by the stair).
        if ($withEntrance) {
            $entry = $rects[$entryIndex];
            $doorWidth = $entry['type'] === 'majlis' ? 1.1 : 1.0;
            $doorOffset = max(0.1, min($entry['x'] + 0.25, $width - $doorWidth - 0.1));
            $seq++;
            $openings['front'][] = [
                'id' => $idPrefix . 'door_' . $seq, 'type' => 'door', 'offset' => round($doorOffset, 3),
                'width' => $doorWidth, 'height' => 2.1, 'sill_height' => 0.0,
            ];
        }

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
                    'id' => $idPrefix . 'window_' . $seq, 'type' => 'window', 'offset' => round(max(0.05, $offset), 3),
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
                'id' => $idPrefix . 'wall_ext_' . $side,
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
    private function furniture(array $rects, string $idPrefix = ''): array
    {
        $out = [];
        $seq = 0;
        $add = function (array $rect, string $type, string $label, float $dx, float $dy, float $w, float $d) use (&$out, &$seq, $idPrefix): void {
            $w = min($w, $rect['width'] - 0.3);
            $d = min($d, $rect['depth'] - 0.3);
            if ($w < 0.4 || $d < 0.4) {
                return;
            }
            $x = max($rect['x'] + 0.15, min($rect['x'] + $dx, $rect['x'] + $rect['width'] - $w - 0.15));
            $y = max($rect['y'] + 0.15, min($rect['y'] + $dy, $rect['y'] + $rect['depth'] - $d - 0.15));
            $seq++;
            $out[] = [
                'id' => $idPrefix . 'furn_' . $seq, 'type' => $type,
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
