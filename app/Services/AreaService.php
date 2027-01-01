<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

final class AreaService
{
    /** Room area in square metres: length (m) x width (m). Always derived, never stored. */
    public static function roomArea(float $length, float $width): float
    {
        self::assertDimension($length, 'طول الغرفة');
        self::assertDimension($width, 'عرض الغرفة');
        return round($length * $width, 2);
    }

    public static function landAreaFromSides(?float $length, ?float $width): ?float
    {
        if ($length === null || $width === null) {
            return null;
        }
        self::assertDimension($length, 'طول الأرض');
        self::assertDimension($width, 'عرض الأرض');
        return round($length * $width, 2);
    }

    public static function assertDimension(float $value, string $label): void
    {
        if (!is_finite($value) || $value <= 0 || $value > 10000) {
            throw new InvalidArgumentException($label . ' يجب أن يكون رقماً أكبر من صفر وبوحدة المتر.');
        }
    }
}
