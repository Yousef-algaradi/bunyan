<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Block (masonry unit) count estimate.
 *
 * The user must supply the block face dimensions and mortar joint thickness;
 * nothing is assumed. Face area per block including joints:
 *   (block_length + joint) × (block_height + joint)   [m²]
 * Count = ceil( net_wall_area ÷ face_area × (1 + waste_percent ÷ 100) )
 * Net wall area already deducts door/window openings.
 * When any required input is missing the result is explicitly incomplete
 * and no misleading number is produced.
 */
final class BlockCalculator
{
    /**
     * @return array{complete:bool,missing:string[],count:?int,face_area:?float,net_wall_area:float,waste_percent:float,unit:string,formula:string,assumptions:string}
     */
    public static function estimate(
        float $netWallArea,
        ?float $blockLength,
        ?float $blockHeight,
        ?float $mortarJoint,
        float $wastePercent = 0.0
    ): array {
        AreaCalculator::nonNegative($netWallArea, 'مساحة الجدران الصافية');
        if (!is_finite($wastePercent) || $wastePercent < 0 || $wastePercent > 100) {
            throw new InvalidArgumentException('نسبة الهدر يجب أن تكون بين 0 و100%.');
        }
        $missing = [];
        if ($blockLength === null) {
            $missing[] = 'طول البلوك (م)';
        }
        if ($blockHeight === null) {
            $missing[] = 'ارتفاع البلوك (م)';
        }
        if ($mortarJoint === null) {
            $missing[] = 'سماكة فواصل المونة (م)';
        }
        $base = [
            'complete' => false,
            'missing' => $missing,
            'count' => null,
            'face_area' => null,
            'net_wall_area' => round($netWallArea, 3),
            'waste_percent' => $wastePercent,
            'unit' => 'حبة بلوك',
            'formula' => 'العدد = تقريب لأعلى(المساحة الصافية ÷ ((طول البلوك+الفاصل) × (ارتفاع البلوك+الفاصل)) × (1 + الهدر%))',
            'assumptions' => 'أبعاد البلوك والفواصل والهدر مدخلة من المستخدم؛ المساحة الصافية بعد خصم الفتحات.',
        ];
        if ($missing !== []) {
            return $base;
        }
        AreaCalculator::positive((float) $blockLength, 'طول البلوك');
        AreaCalculator::positive((float) $blockHeight, 'ارتفاع البلوك');
        if ($mortarJoint < 0 || $mortarJoint > 0.2) {
            throw new InvalidArgumentException('سماكة فواصل المونة يجب أن تكون بين 0 و0.2 م.');
        }
        $faceArea = ($blockLength + $mortarJoint) * ($blockHeight + $mortarJoint);
        $count = (int) ceil($netWallArea / $faceArea * (1 + $wastePercent / 100));
        $base['complete'] = true;
        $base['count'] = $count;
        $base['face_area'] = round($faceArea, 4);
        return $base;
    }
}
