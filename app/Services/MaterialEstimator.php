<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Generic material quantity from a user-supplied consumption coefficient.
 * Quantity = base_quantity × coefficient × (1 + waste_percent ÷ 100).
 * The coefficient (e.g. kg of mortar per m² of wall) is entered and
 * documented by the user — BUNYAN never invents consumption rates.
 * Missing coefficient or base makes the result explicitly incomplete.
 */
final class MaterialEstimator
{
    /**
     * @return array{complete:bool,missing:string[],quantity:?float,base_quantity:?float,coefficient:?float,waste_percent:float,unit:string,formula:string,assumptions:string}
     */
    public static function estimate(
        ?float $baseQuantity,
        ?float $coefficient,
        float $wastePercent = 0.0,
        string $unit = '',
        string $baseLabel = 'الكمية الأساسية'
    ): array {
        if (!is_finite($wastePercent) || $wastePercent < 0 || $wastePercent > 100) {
            throw new InvalidArgumentException('نسبة الهدر يجب أن تكون بين 0 و100%.');
        }
        $missing = [];
        if ($baseQuantity === null) {
            $missing[] = $baseLabel;
        }
        if ($coefficient === null) {
            $missing[] = 'معامل الاستهلاك (يدخله المستخدم ويوثقه)';
        }
        $result = [
            'complete' => false,
            'missing' => $missing,
            'quantity' => null,
            'base_quantity' => $baseQuantity,
            'coefficient' => $coefficient,
            'waste_percent' => $wastePercent,
            'unit' => $unit,
            'formula' => 'الكمية = الأساس × معامل الاستهلاك × (1 + الهدر%)',
            'assumptions' => 'معامل الاستهلاك والهدر مدخلان وموثقان من المستخدم؛ لا معاملات افتراضية مخترعة.',
        ];
        if ($missing !== []) {
            return $result;
        }
        AreaCalculator::nonNegative((float) $baseQuantity, $baseLabel);
        if ($coefficient <= 0 || !is_finite($coefficient)) {
            throw new InvalidArgumentException('معامل الاستهلاك يجب أن يكون أكبر من صفر.');
        }
        $result['complete'] = true;
        $result['quantity'] = round($baseQuantity * $coefficient * (1 + $wastePercent / 100), 3);
        return $result;
    }
}
