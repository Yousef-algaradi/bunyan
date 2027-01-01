<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Reference implementation of the editor coordinate transform.
 * World coordinates are meters (x right, y down, origin top-left).
 * Canvas coordinates are pixels: canvas = origin + world * scale (px per meter).
 * The JavaScript editor mirrors these exact formulas; it never stores pixels as dimensions.
 */
final class CoordinateTransform
{
    /** @return array{x:float,y:float} */
    public static function worldToCanvas(float $x, float $y, float $scale, float $originX, float $originY): array
    {
        return ['x' => $originX + $x * $scale, 'y' => $originY + $y * $scale];
    }

    /** @return array{x:float,y:float} */
    public static function canvasToWorld(float $px, float $py, float $scale, float $originX, float $originY): array
    {
        if ($scale <= 0) {
            throw new \InvalidArgumentException('مقياس الرسم يجب أن يكون أكبر من صفر.');
        }
        return ['x' => ($px - $originX) / $scale, 'y' => ($py - $originY) / $scale];
    }

    public static function snap(float $value, float $step): float
    {
        if ($step <= 0) {
            return round($value, 3);
        }
        return round(round($value / $step) * $step, 3);
    }

    public static function wallLength(float $x1, float $y1, float $x2, float $y2): float
    {
        return hypot($x2 - $x1, $y2 - $y1);
    }
}
