<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Area calculations. All inputs in metres, results in square metres (m²).
 * Formulas are documented per method; no engineering coefficients are invented here.
 */
final class AreaCalculator
{
    /** Rectangle area = width (m) × depth (m). Used for rooms. */
    public static function rectangle(float $width, float $depth): float
    {
        self::positive($width, 'العرض');
        self::positive($depth, 'العمق');
        return round($width * $depth, 3);
    }

    /** Gross wall face area = wall length (m) × wall height (m), before openings. */
    public static function wallGross(float $length, float $height): float
    {
        self::positive($length, 'طول الجدار');
        self::positive($height, 'ارتفاع الجدار');
        return round($length * $height, 3);
    }

    /**
     * Total openings area = Σ (opening width × opening height).
     *
     * @param array<int,array{width:mixed,height:mixed}> $openings
     */
    public static function openings(array $openings): float
    {
        $total = 0.0;
        foreach ($openings as $opening) {
            $width = (float) ($opening['width'] ?? 0);
            $height = (float) ($opening['height'] ?? 0);
            self::positive($width, 'عرض الفتحة');
            self::positive($height, 'ارتفاع الفتحة');
            $total += $width * $height;
        }
        return round($total, 3);
    }

    /** Net wall area = gross area − openings area. Never negative. */
    public static function wallNet(float $length, float $height, array $openings): float
    {
        $net = self::wallGross($length, $height) - self::openings($openings);
        if ($net < -0.001) {
            throw new InvalidArgumentException('مساحة الفتحات أكبر من مساحة الجدار الإجمالية؛ راجع أبعاد الفتحات.');
        }
        return round(max(0.0, $net), 3);
    }

    public static function positive(float $value, string $label): void
    {
        if (!is_finite($value) || $value <= 0 || $value > 100000) {
            throw new InvalidArgumentException($label . ' يجب أن يكون رقماً أكبر من صفر بالمتر.');
        }
    }

    public static function nonNegative(float $value, string $label): void
    {
        if (!is_finite($value) || $value < 0 || $value > 100000000) {
            throw new InvalidArgumentException($label . ' لا يمكن أن يكون سالباً.');
        }
    }
}
