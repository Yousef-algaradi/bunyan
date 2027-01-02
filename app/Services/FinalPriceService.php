<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * The one final estimated price for builder v3, computed in PHP from the
 * plan geometry itself (all floors) × documented market catalog prices.
 *
 * What each line includes — so nothing is counted twice:
 * - Cement bags: structural concrete (slabs/beams/columns/foundations
 *   amortized per flat m²) + block mortar. Concrete is NOT a separate line.
 * - Steel: rebar per flat m². Block: net wall area after openings.
 * - Labor line: structure labor as a ratio of structure materials, also
 *   covering formwork and the unpriced consumables (sand/aggregate/water)
 *   for which no documented Sanaa price exists — a labeled planning
 *   assumption, not a market price.
 * - Finishing per flat m² (level package): tile, paint, doors, basic
 *   electrical/plumbing. Tile is therefore never added separately.
 * - Aluminum windows: by window-opening area, assumed outside the
 *   finishing package.
 * - Furniture: by catalog_key when present, else by type when a documented
 *   price exists; unpriced pieces are listed at 0 with an explicit note.
 *
 * Every coefficient below is a planning assumption (افتراض تخطيطي) for an
 * early estimate — not structural design and not a contractor quote.
 */
final class FinalPriceService
{
    /** Block face 0.40 × 0.20 m (20cm block) + 5% waste/breakage. */
    private const BLOCK_FACE_AREA_M2 = 0.4 * 0.2;
    private const BLOCK_WASTE_RATIO = 1.05;

    /**
     * Cement bags per flat (slab) m² for structural concrete.
     * Planning basis: ≈0.15 m³ concrete per flat m² (slab + beams + columns
     * + foundations amortized) × ≈350 kg cement/m³ ÷ 50 kg/bag ≈ 1.05.
     */
    private const CEMENT_BAGS_PER_SLAB_M2 = 1.05;
    /**
     * Extra cement bags per net wall m² for block mortar.
     * Planning basis: ≈0.02 m³ mortar per wall m² × ≈250 kg cement/m³ ÷ 50 ≈ 0.10.
     */
    private const MORTAR_BAGS_PER_WALL_M2 = 0.10;

    /**
     * Rebar kg per flat m². Planning assumption for a low-rise residential
     * RC frame incl. foundations amortized (typical early-estimate band
     * 40–65 kg/m²); 50 is the mid planning value, not a structural calc.
     */
    private const STEEL_KG_PER_SLAB_M2 = 50.0;

    /**
     * Structure labor (+ formwork + unpriced sand/aggregate/water) as a
     * ratio of structure materials (cement + steel + block). Explicit
     * planning assumption «افتراض تخطيطي بُنيان — ليس سعر سوق»: no documented
     * Sanaa labor/sand price was found, so a ratio is used instead of an
     * invented fixed rate, and it moves with material prices.
     */
    private const LABOR_RATIO = 0.40;

    private const FINISH_KEYS = [
        'economic' => 'finishing_economic_m2',
        'medium' => 'finishing_medium_m2',
        'luxury' => 'finishing_luxury_m2',
    ];

    private const FINISH_LABELS = [
        'economic' => 'التشطيب الاقتصادي',
        'medium' => 'التشطيب المتوسط',
        'luxury' => 'التشطيب الفاخر',
    ];

    /** Furniture type => documented catalog key (only where a real price exists). */
    private const TYPE_PRICE_KEYS = [
        'sofa' => 'sofa_3',
        'bed' => 'bed_single',
        'dining_table' => 'dining_set',
        'rug' => 'rug',
    ];

    /**
     * @param array<string,mixed> $plan validated plan document (any schema version)
     * @param array<string,array<string,mixed>> $catalogPrices catalog keyed by item_key
     *        (MarketPriceService::catalog() shape: price, title_ar, unit_ar, source_name, price_date)
     * @param string $finishLevel economic|medium|luxury
     * @return array{total:float,structure:float,finishing:float,furniture:float,
     *               lines:array<int,array{label:string,quantity:float,unit:string,unit_price:?float,amount:float,source:?string,price_date:?string,category:string}>,
     *               assumptions:string[],updated_at:?string,generated_at:string,source_summary:string,
     *               slab_area:float,net_wall_area:float,window_area:float,currency:string}
     */
    public static function price(array $plan, array $catalogPrices, string $finishLevel): array
    {
        if (!isset(self::FINISH_KEYS[$finishLevel])) {
            throw new InvalidArgumentException('مستوى التشطيب يجب أن يكون economic أو medium أو luxury.');
        }
        $floors = is_array($plan['floors'] ?? null) ? $plan['floors'] : [];
        if ($floors === []) {
            throw new InvalidArgumentException('المخطط بلا طوابق؛ لا يمكن حساب السعر النهائي.');
        }

        $slabArea = 0.0;
        $netWallArea = 0.0;
        $windowArea = 0.0;
        /** @var array<string,int> $furnitureCounts catalog key (or 'unpriced:type') => count */
        $furnitureCounts = [];
        foreach ($floors as $floor) {
            if (!is_array($floor)) {
                continue;
            }
            $slabArea += self::floorFootprintArea($floor);
            foreach (is_array($floor['walls'] ?? null) ? $floor['walls'] : [] as $wall) {
                if (!is_array($wall)) {
                    continue;
                }
                $length = hypot(
                    (float) ($wall['x2'] ?? 0) - (float) ($wall['x1'] ?? 0),
                    (float) ($wall['y2'] ?? 0) - (float) ($wall['y1'] ?? 0)
                );
                $gross = $length * (float) ($wall['height'] ?? 3.2);
                $openingsArea = 0.0;
                foreach (is_array($wall['openings'] ?? null) ? $wall['openings'] : [] as $opening) {
                    if (!is_array($opening)) {
                        continue;
                    }
                    $area = (float) ($opening['width'] ?? 0) * (float) ($opening['height'] ?? 0);
                    $openingsArea += $area;
                    if (($opening['type'] ?? '') === 'window') {
                        $windowArea += $area;
                    }
                }
                $netWallArea += max(0.0, $gross - $openingsArea);
            }
            foreach (is_array($floor['furniture'] ?? null) ? $floor['furniture'] : [] as $item) {
                if (!is_array($item) || ($item['type'] ?? '') === 'stair') {
                    continue; // the stair is structure, never a furniture line
                }
                $key = self::furniturePriceKey($item, $catalogPrices);
                $furnitureCounts[$key] = ($furnitureCounts[$key] ?? 0) + 1;
            }
        }
        if ($slabArea <= 0) {
            throw new InvalidArgumentException('مساحة المخطط صفر؛ لا يمكن حساب السعر النهائي.');
        }

        $lines = [];
        $assumptions = [
            'سعر نهائي تقديري للتخطيط المبكر بأسعار سوق صنعاء الموثقة المصدر والتاريخ؛ ليس عرض مقاول ولا اعتماداً إنشائياً.',
            'الخرسانة ضمن أكياس الإسمنت (معامل لكل م² مسطح + مونة البلوك) وليست بنداً منفصلاً.',
            'باقة التشطيب بالمتر تشمل البلاط والدهان والأبواب والكهرباء والسباكة الأساسية؛ البلاط لا يُحسب منفصلاً حتى لا يتضاعف.',
            'نوافذ الألمنيوم محسوبة بمساحة الفتحات بافتراض أنها خارج باقة التشطيب.',
            'أجور الهيكل نسبة تخطيطية من مواد الهيكل (تشمل القوالب والرمل والركام والماء غير المسعّرة بمصدر موثق) — افتراض تخطيطي بُنيان، ليس سعر سوق.',
        ];

        // --- Structure ---
        $blockCount = (int) ceil($netWallArea / self::BLOCK_FACE_AREA_M2 * self::BLOCK_WASTE_RATIO);
        $cementBags = (int) ceil($slabArea * self::CEMENT_BAGS_PER_SLAB_M2 + $netWallArea * self::MORTAR_BAGS_PER_WALL_M2);
        $steelTons = $slabArea * self::STEEL_KG_PER_SLAB_M2 / 1000.0;

        $structureMaterials = 0.0;
        foreach ([
            ['cement_bag', (float) $cementBags],
            ['steel_ton', round($steelTons, 3)],
            ['block_piece', (float) $blockCount],
        ] as [$key, $quantity]) {
            $line = self::catalogLine($catalogPrices, $key, $quantity, 'structure');
            $lines[] = $line;
            $structureMaterials += $line['amount'];
        }
        $laborAmount = round($structureMaterials * self::LABOR_RATIO);
        $lines[] = [
            'label' => 'أجور الهيكل وملحقاته (قوالب ورمل وركام)',
            'quantity' => round($slabArea, 2),
            'unit' => 'م² مسطح',
            'unit_price' => $slabArea > 0 ? round($laborAmount / $slabArea, 2) : null,
            'amount' => $laborAmount,
            'source' => 'افتراض تخطيطي بُنيان — ليس سعر سوق (نسبة ' . (int) (self::LABOR_RATIO * 100) . '% من مواد الهيكل)',
            'price_date' => null,
            'category' => 'structure',
        ];
        $structure = $structureMaterials + $laborAmount;

        // --- Finishing ---
        $finishLine = self::catalogLine($catalogPrices, self::FINISH_KEYS[$finishLevel], round($slabArea, 2), 'finishing');
        $finishLine['label'] = self::FINISH_LABELS[$finishLevel] . ' (باقة بالمتر المسطح)';
        $lines[] = $finishLine;
        $finishing = $finishLine['amount'];
        if ($windowArea > 0) {
            $windowLine = self::catalogLine($catalogPrices, 'aluminum_window_m2', round($windowArea, 2), 'finishing');
            $lines[] = $windowLine;
            $finishing += $windowLine['amount'];
        }

        // --- Furniture ---
        $furniture = 0.0;
        $unpricedLabels = [];
        foreach ($furnitureCounts as $key => $count) {
            if (str_starts_with($key, 'unpriced:')) {
                $type = substr($key, strlen('unpriced:'));
                $unpricedLabels[] = $type . ' ×' . $count;
                $lines[] = [
                    'label' => 'قطع أثاث صغيرة — ضمن التشطيب',
                    'quantity' => (float) $count,
                    'unit' => 'قطعة',
                    'unit_price' => null,
                    'amount' => 0.0,
                    'source' => 'لا سعر سوق موثق؛ مستبعدة من المجموع',
                    'price_date' => null,
                    'category' => 'furniture',
                ];
                continue;
            }
            $line = self::catalogLine($catalogPrices, $key, (float) $count, 'furniture');
            $lines[] = $line;
            $furniture += $line['amount'];
        }
        if ($unpricedLabels !== []) {
            $assumptions[] = 'قطع أثاث بلا سعر موثق لم تدخل في المجموع (تُعد ضمن التشطيب): ' . implode('، ', $unpricedLabels) . '.';
        }

        $priceDates = array_filter(array_column($lines, 'price_date'));
        $updatedAt = $priceDates !== [] ? max($priceDates) : null;
        $sources = array_values(array_unique(array_filter(array_map(
            static fn (array $line): ?string => $line['price_date'] !== null ? $line['source'] : null,
            $lines
        ))));

        return [
            'total' => $structure + $finishing + $furniture,
            'structure' => $structure,
            'finishing' => $finishing,
            'furniture' => $furniture,
            'lines' => $lines,
            'assumptions' => $assumptions,
            // Latest documented price date used — «آخر تحديث موثق», not generation time.
            'updated_at' => $updatedAt,
            'generated_at' => date('Y-m-d H:i:s'),
            'source_summary' => 'بأسعار سوق صنعاء (ريال يمني)'
                . ($updatedAt !== null ? ' • آخر تحديث موثق: ' . $updatedAt : '')
                . ($sources !== [] ? ' • المصادر: ' . implode('؛ ', $sources) : ''),
            'slab_area' => round($slabArea, 2),
            'net_wall_area' => round($netWallArea, 2),
            'window_area' => round($windowArea, 2),
            'currency' => 'YER',
        ];
    }

    /**
     * Flat (footprint) area of one floor: bounding box of its walls, falling
     * back to rooms. Generated plans tile the footprint, so the box is exact.
     *
     * @param array<string,mixed> $floor
     */
    private static function floorFootprintArea(array $floor): float
    {
        $minX = $minY = PHP_FLOAT_MAX;
        $maxX = $maxY = -PHP_FLOAT_MAX;
        foreach (is_array($floor['walls'] ?? null) ? $floor['walls'] : [] as $wall) {
            if (!is_array($wall)) {
                continue;
            }
            foreach ([['x1', 'y1'], ['x2', 'y2']] as [$kx, $ky]) {
                $minX = min($minX, (float) ($wall[$kx] ?? 0));
                $maxX = max($maxX, (float) ($wall[$kx] ?? 0));
                $minY = min($minY, (float) ($wall[$ky] ?? 0));
                $maxY = max($maxY, (float) ($wall[$ky] ?? 0));
            }
        }
        if ($maxX > $minX && $maxY > $minY) {
            return ($maxX - $minX) * ($maxY - $minY);
        }
        foreach (is_array($floor['rooms'] ?? null) ? $floor['rooms'] : [] as $room) {
            if (!is_array($room)) {
                continue;
            }
            $minX = min($minX, (float) ($room['x'] ?? 0));
            $minY = min($minY, (float) ($room['y'] ?? 0));
            $maxX = max($maxX, (float) ($room['x'] ?? 0) + (float) ($room['width'] ?? 0));
            $maxY = max($maxY, (float) ($room['y'] ?? 0) + (float) ($room['depth'] ?? 0));
        }
        return $maxX > $minX && $maxY > $minY ? ($maxX - $minX) * ($maxY - $minY) : 0.0;
    }

    /**
     * Catalog key to price one furniture item by: its catalog_key when that
     * key is priced in the catalog, else the documented type mapping, else
     * 'unpriced:<type>' (listed at 0, never invented).
     *
     * @param array<string,mixed> $item
     * @param array<string,array<string,mixed>> $catalogPrices
     */
    private static function furniturePriceKey(array $item, array $catalogPrices): string
    {
        $catalogKey = is_string($item['catalog_key'] ?? null) ? trim($item['catalog_key']) : '';
        if ($catalogKey !== '' && isset($catalogPrices[$catalogKey])) {
            return $catalogKey;
        }
        $type = is_string($item['type'] ?? null) ? $item['type'] : 'unknown';
        $mapped = self::TYPE_PRICE_KEYS[$type] ?? null;
        if ($mapped !== null && isset($catalogPrices[$mapped])) {
            return $mapped;
        }
        // A catalog_key with no catalog price (e.g. coffee_table) stays honest.
        return 'unpriced:' . ($catalogKey !== '' ? $catalogKey : $type);
    }

    /**
     * One priced line from the catalog. Missing core prices throw instead of
     * silently pricing at zero — a wrong total is worse than an error.
     *
     * @param array<string,array<string,mixed>> $catalogPrices
     * @return array{label:string,quantity:float,unit:string,unit_price:float,amount:float,source:?string,price_date:?string,category:string}
     */
    private static function catalogLine(array $catalogPrices, string $key, float $quantity, string $category): array
    {
        $item = $catalogPrices[$key] ?? null;
        if (!is_array($item) || !is_numeric($item['price'] ?? null) || (float) $item['price'] <= 0) {
            throw new InvalidArgumentException('سعر السوق الموثق غير متوفر للصنف: ' . $key);
        }
        $unitPrice = (float) $item['price'];
        return [
            'label' => (string) ($item['title_ar'] ?? $key),
            'quantity' => $quantity,
            'unit' => (string) ($item['unit_ar'] ?? ''),
            'unit_price' => $unitPrice,
            'amount' => round($quantity * $unitPrice),
            'source' => isset($item['source_name']) ? (string) $item['source_name'] : null,
            'price_date' => isset($item['price_date']) && $item['price_date'] !== null ? (string) $item['price_date'] : null,
            'category' => $category,
        ];
    }
}
