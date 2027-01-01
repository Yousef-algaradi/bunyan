<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Volume calculations. Inputs in metres, results in cubic metres (m³).
 */
final class VolumeCalculator
{
    /** Box volume = length × width × height (all metres). */
    public static function box(float $length, float $width, float $height): float
    {
        AreaCalculator::positive($length, 'الطول');
        AreaCalculator::positive($width, 'العرض');
        AreaCalculator::positive($height, 'الارتفاع');
        return round($length * $width * $height, 3);
    }

    /** Wall volume = net wall face area (m², openings deducted) × thickness (m). */
    public static function wall(float $netArea, float $thickness): float
    {
        AreaCalculator::nonNegative($netArea, 'مساحة الجدار الصافية');
        AreaCalculator::positive($thickness, 'سماكة الجدار');
        return round($netArea * $thickness, 3);
    }
}
