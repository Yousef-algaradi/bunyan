<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Concrete volume for user-dimensioned elements only.
 * Element volume = length × width × height × count (metres → m³),
 * then optional user waste percent is applied to the total.
 * This estimates volume for planning; it is NOT structural design
 * (no foundations/columns/beams/reinforcement design is produced).
 * Elements with missing dimensions make the result explicitly incomplete.
 */
final class ConcreteEstimator
{
    /**
     * @param array<int,array{name?:string,length:?float,width:?float,height:?float,count:?int}> $elements
     * @return array{complete:bool,missing:string[],elements:array<int,array{name:string,volume:?float}>,net_volume:?float,waste_percent:float,total_volume:?float,unit:string,formula:string,assumptions:string}
     */
    public static function estimate(array $elements, float $wastePercent = 0.0): array
    {
        if (!is_finite($wastePercent) || $wastePercent < 0 || $wastePercent > 100) {
            throw new InvalidArgumentException('نسبة هدر الخرسانة يجب أن تكون بين 0 و100%.');
        }
        $missing = [];
        $rows = [];
        $net = 0.0;
        if ($elements === []) {
            $missing[] = 'عنصر خرساني واحد على الأقل بأبعاده (طول × عرض × ارتفاع × عدد)';
        }
        foreach ($elements as $i => $element) {
            $name = trim((string) ($element['name'] ?? '')) ?: 'عنصر ' . ($i + 1);
            $length = $element['length'] ?? null;
            $width = $element['width'] ?? null;
            $height = $element['height'] ?? null;
            $count = $element['count'] ?? null;
            if ($length === null || $width === null || $height === null || $count === null) {
                $missing[] = 'أبعاد/عدد «' . $name . '»';
                $rows[] = ['name' => $name, 'volume' => null];
                continue;
            }
            if ((int) $count < 1) {
                throw new InvalidArgumentException('عدد «' . $name . '» يجب أن يكون 1 على الأقل.');
            }
            $volume = VolumeCalculator::box((float) $length, (float) $width, (float) $height) * (int) $count;
            $net += $volume;
            $rows[] = ['name' => $name, 'volume' => round($volume, 3)];
        }
        $complete = $missing === [];
        return [
            'complete' => $complete,
            'missing' => $missing,
            'elements' => $rows,
            'net_volume' => $complete ? round($net, 3) : null,
            'waste_percent' => $wastePercent,
            'total_volume' => $complete ? round($net * (1 + $wastePercent / 100), 3) : null,
            'unit' => 'م³ خرسانة',
            'formula' => 'حجم العنصر = الطول × العرض × الارتفاع × العدد؛ الإجمالي = الصافي × (1 + الهدر%)',
            'assumptions' => 'الأبعاد والعدد والهدر مدخلة من المستخدم. تقدير حجم للتخطيط فقط، وليس تصميماً إنشائياً.',
        ];
    }
}
