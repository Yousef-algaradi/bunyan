<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Wall quantities derived from one plan wall (Plan Schema v1, metres).
 * Length = Euclidean distance between endpoints.
 * Gross area = length × height. Net area = gross − Σ openings.
 * Volume = net area × thickness.
 */
final class WallCalculator
{
    public static function length(array $wall): float
    {
        $dx = (float) $wall['x2'] - (float) $wall['x1'];
        $dy = (float) $wall['y2'] - (float) $wall['y1'];
        $length = sqrt($dx * $dx + $dy * $dy);
        AreaCalculator::positive($length, 'طول الجدار');
        return round($length, 3);
    }

    /**
     * @param array<string,mixed> $wall
     * @return array{id:string,length:float,height:float,thickness:float,gross_area:float,openings_area:float,net_area:float,volume:float,openings_count:int,unit:string,formula:string}
     */
    public static function summarize(array $wall): array
    {
        $length = self::length($wall);
        $height = (float) $wall['height'];
        $thickness = (float) $wall['thickness'];
        $openings = is_array($wall['openings'] ?? null) ? $wall['openings'] : [];
        $gross = AreaCalculator::wallGross($length, $height);
        $openingsArea = AreaCalculator::openings($openings);
        $net = AreaCalculator::wallNet($length, $height, $openings);
        return [
            'id' => (string) ($wall['id'] ?? ''),
            'length' => $length,
            'height' => $height,
            'thickness' => $thickness,
            'gross_area' => $gross,
            'openings_area' => $openingsArea,
            'net_area' => $net,
            'volume' => VolumeCalculator::wall($net, $thickness),
            'openings_count' => count($openings),
            'unit' => 'م² للمساحة، م³ للحجم',
            'formula' => 'الصافي = (الطول × الارتفاع) − مجموع مساحات الفتحات؛ الحجم = الصافي × السماكة',
        ];
    }
}
