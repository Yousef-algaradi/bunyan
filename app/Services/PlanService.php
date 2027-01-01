<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\FloorPlan;
use InvalidArgumentException;

final class PlanService
{
    public function __construct(private FloorPlan $plans, private PlanValidator $validator = new PlanValidator())
    {
    }

    /** Empty starter document for a floor (meters, schema_version 1). @return array<string,mixed> */
    public static function emptyPlan(string $floorName = 'الطابق الأرضي', float $height = 3.2, int $floorNumber = 0): array
    {
        return [
            'schema_version' => 1,
            'unit' => 'meter',
            'coordinate_system' => ['origin' => 'top_left', 'x_axis' => 'right', 'y_axis' => 'down'],
            'floors' => [[
                'id' => 'floor_' . max(0, $floorNumber) . '_' . bin2hex(random_bytes(3)),
                'name' => $floorName !== '' ? $floorName : 'الطابق الأرضي',
                'elevation' => round(max(0, $floorNumber) * $height, 3),
                'height' => $height,
                'walls' => [],
                'rooms' => [],
            ]],
            'dimensions' => [],
        ];
    }

    public function create(int $projectId, ?int $floorId, string $name, int $userId): int
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 190) {
            throw new InvalidArgumentException('اسم المخطط مطلوب (190 حرفاً كحد أقصى).');
        }
        $floorName = 'الطابق الأرضي';
        $height = 3.2;
        $number = 0;
        if ($floorId !== null) {
            $floor = $this->plans->floorInProject($projectId, $floorId);
            if ($floor === null) {
                throw new InvalidArgumentException('الطابق المختار لا ينتمي إلى هذا المشروع.');
            }
            $floorName = (string) $floor['name'];
            $height = max(0.5, (float) $floor['height']);
            $number = (int) $floor['floor_number'];
        }
        $plan = $this->validator->validate(self::emptyPlan($floorName, $height, $number));
        return $this->plans->create($projectId, $floorId, $name, self::encode($plan), $userId);
    }

    /** Validates raw JSON from the editor and stores it as a new version. Returns version number. */
    public function save(int $planId, string $rawJson, int $userId): int
    {
        $decoded = json_decode($rawJson, true);
        if (!is_array($decoded)) {
            throw new InvalidArgumentException('بيانات المخطط ليست JSON صالحاً.');
        }
        $plan = $this->validator->validate($decoded);
        return $this->plans->saveVersion($planId, self::encode($plan), $userId, 'حفظ من المحرر');
    }

    /** Restores an old version as a NEW current version, keeping full history. */
    public function restore(int $planId, int $versionNumber, int $userId): int
    {
        $version = $this->plans->version($planId, $versionNumber);
        if ($version === null) {
            throw new InvalidArgumentException('الإصدار المطلوب غير موجود.');
        }
        $decoded = json_decode((string) $version['plan_data'], true);
        if (!is_array($decoded)) {
            throw new InvalidArgumentException('بيانات الإصدار السابق غير صالحة.');
        }
        $plan = $this->validator->validate($decoded);
        return $this->plans->saveVersion($planId, self::encode($plan), $userId, 'استرجاع الإصدار ' . $versionNumber);
    }

    /** @param array<string,mixed> $plan */
    public static function encode(array $plan): string
    {
        return (string) json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
