<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Validates and normalizes a floor-plan document (schema_version 1, 2 or 3, unit = meter).
 * See docs/PLAN-SCHEMA.md. Rejects illogical values and broken relations:
 * duplicate ids, openings outside/overlapping on their wall, non-positive dimensions.
 * Schema v2 adds floors[].furniture[]; furniture sent with v1 is accepted and the
 * normalized output is upgraded to v2. Schema v3 (builder «ابنِ بيتك») adds optional
 * rooms[].type (closed list), furniture[].catalog_key (market catalog key) and
 * furniture[].room_id (must reference a room on the same floor); any of them in the
 * input upgrades the normalized output to v3. Plans without furniture/v3 fields keep
 * their input version, so old v1/v2 documents stay valid and downstream
 * 3D/calculations (which ignore the extra fields) do not break.
 * It does NOT claim to detect every geometric conflict (e.g. crossing walls).
 */
final class PlanValidator
{
    private const MAX_COORD = 500.0;
    private const EPS = 0.001;
    private const MAX_FURNITURE_PER_FLOOR = 500;
    /** @var list<string> */
    public const FURNITURE_TYPES = [
        'sofa', 'armchair', 'bed', 'table', 'dining_table', 'chair', 'wardrobe',
        'desk', 'kitchen_counter', 'bathroom_fixture', 'stair', 'tv_unit', 'rug',
    ];
    /** Room types (schema v3, closed list). @var list<string> */
    public const ROOM_TYPES = [
        'majlis', 'living', 'kitchen', 'bedroom', 'children', 'bathroom', 'office',
        'storage', 'balcony', 'laundry', 'hall', 'stair', 'other',
    ];
    /** Safe market-catalog key pattern for furniture.catalog_key (v3). */
    private const CATALOG_KEY_PATTERN = '/^[a-z][a-z0-9_]{1,63}$/';

    /** @param array<string,mixed> $plan @return array<string,mixed> normalized plan */
    public function validate(array $plan): array
    {
        $inputVersion = (int) ($plan['schema_version'] ?? 0);
        if (!in_array($inputVersion, [1, 2, 3], true)) {
            throw new InvalidArgumentException('إصدار مخطط غير مدعوم؛ المتوقع schema_version = 1 أو 2 أو 3.');
        }
        if (($plan['unit'] ?? '') !== 'meter') {
            throw new InvalidArgumentException('وحدة بيانات المخطط يجب أن تكون المتر (unit = meter).');
        }
        $cs = is_array($plan['coordinate_system'] ?? null) ? $plan['coordinate_system'] : [];
        if (($cs['origin'] ?? 'top_left') !== 'top_left' || ($cs['x_axis'] ?? 'right') !== 'right' || ($cs['y_axis'] ?? 'down') !== 'down') {
            throw new InvalidArgumentException('نظام الإحداثيات المعتمد: الأصل أعلى اليسار، x لليمين، y للأسفل.');
        }
        $floors = $plan['floors'] ?? null;
        if (!is_array($floors) || $floors === [] || count($floors) > 20) {
            throw new InvalidArgumentException('المخطط يجب أن يحتوي على طابق واحد على الأقل (20 كحد أقصى).');
        }

        $ids = [];
        $outFloors = [];
        $hasFurniture = false;
        $hasV3Fields = false;
        foreach ($floors as $floor) {
            if (!is_array($floor)) {
                throw new InvalidArgumentException('بيانات طابق غير صالحة في المخطط.');
            }
            $floorId = $this->id($floor['id'] ?? null, $ids, 'الطابق');
            $walls = is_array($floor['walls'] ?? null) ? $floor['walls'] : [];
            $rooms = is_array($floor['rooms'] ?? null) ? $floor['rooms'] : [];
            if (count($walls) > 500 || count($rooms) > 500) {
                throw new InvalidArgumentException('عدد العناصر في الطابق يتجاوز الحد المسموح (500).');
            }
            $outWalls = [];
            foreach ($walls as $wall) {
                $outWalls[] = $this->wall(is_array($wall) ? $wall : [], $ids);
            }
            $outRooms = [];
            $roomIds = [];
            foreach ($rooms as $room) {
                $normalizedRoom = $this->room(is_array($room) ? $room : [], $ids);
                $roomIds[$normalizedRoom['id']] = true;
                $hasV3Fields = $hasV3Fields || isset($normalizedRoom['type']);
                $outRooms[] = $normalizedRoom;
            }
            $furniture = $floor['furniture'] ?? [];
            if (!is_array($furniture)) {
                throw new InvalidArgumentException('بيانات الأثاث في الطابق غير صالحة.');
            }
            if (count($furniture) > self::MAX_FURNITURE_PER_FLOOR) {
                throw new InvalidArgumentException('عدد عناصر الأثاث في الطابق يتجاوز الحد المسموح (500).');
            }
            $outFurniture = [];
            foreach ($furniture as $item) {
                if (!is_array($item)) {
                    throw new InvalidArgumentException('بيانات عنصر أثاث غير صالحة في المخطط.');
                }
                $normalizedItem = $this->furniture($item, $ids, $roomIds);
                $hasV3Fields = $hasV3Fields || isset($normalizedItem['catalog_key']) || isset($normalizedItem['room_id']);
                $outFurniture[] = $normalizedItem;
            }
            $hasFurniture = $hasFurniture || $outFurniture !== [];
            $outFloors[] = [
                'id' => $floorId,
                'name' => $this->name($floor['name'] ?? 'طابق', 'اسم الطابق'),
                'elevation' => $this->num($floor['elevation'] ?? 0, 'منسوب الطابق', -20, 300),
                'height' => $this->num($floor['height'] ?? 3.2, 'ارتفاع الطابق', 0.5, 20),
                'walls' => $outWalls,
                'rooms' => $outRooms,
                'furniture' => $outFurniture,
            ];
        }

        $dimensions = [];
        foreach (is_array($plan['dimensions'] ?? null) ? $plan['dimensions'] : [] as $dim) {
            if (!is_array($dim)) {
                throw new InvalidArgumentException('بيانات بُعد غير صالحة في المخطط.');
            }
            $dimensions[] = [
                'id' => $this->id($dim['id'] ?? null, $ids, 'البُعد'),
                'x1' => $this->num($dim['x1'] ?? null, 'إحداثي البُعد', -self::MAX_COORD, self::MAX_COORD),
                'y1' => $this->num($dim['y1'] ?? null, 'إحداثي البُعد', -self::MAX_COORD, self::MAX_COORD),
                'x2' => $this->num($dim['x2'] ?? null, 'إحداثي البُعد', -self::MAX_COORD, self::MAX_COORD),
                'y2' => $this->num($dim['y2'] ?? null, 'إحداثي البُعد', -self::MAX_COORD, self::MAX_COORD),
                'label' => $this->name($dim['label'] ?? '', 'تسمية البُعد', true),
            ];
        }

        return [
            // Upgrade to v3 when v3 fields are present (or input was v3), to v2
            // when furniture is present (even if sent as v1) or input was v2;
            // otherwise keep v1 for full backward compatibility.
            'schema_version' => ($hasV3Fields || $inputVersion === 3) ? 3
                : (($hasFurniture || $inputVersion === 2) ? 2 : 1),
            'unit' => 'meter',
            'coordinate_system' => ['origin' => 'top_left', 'x_axis' => 'right', 'y_axis' => 'down'],
            'floors' => $outFloors,
            'dimensions' => $dimensions,
        ];
    }

    /** @param array<string,mixed> $wall @param array<string,bool> $ids @return array<string,mixed> */
    private function wall(array $wall, array &$ids): array
    {
        $id = $this->id($wall['id'] ?? null, $ids, 'الجدار');
        $x1 = $this->num($wall['x1'] ?? null, 'إحداثي الجدار', -self::MAX_COORD, self::MAX_COORD);
        $y1 = $this->num($wall['y1'] ?? null, 'إحداثي الجدار', -self::MAX_COORD, self::MAX_COORD);
        $x2 = $this->num($wall['x2'] ?? null, 'إحداثي الجدار', -self::MAX_COORD, self::MAX_COORD);
        $y2 = $this->num($wall['y2'] ?? null, 'إحداثي الجدار', -self::MAX_COORD, self::MAX_COORD);
        $length = CoordinateTransform::wallLength($x1, $y1, $x2, $y2);
        if ($length < 0.1) {
            throw new InvalidArgumentException('طول الجدار يجب ألا يقل عن 0.10 م.');
        }
        $height = $this->num($wall['height'] ?? 3.2, 'ارتفاع الجدار', 0.5, 20);
        $thickness = $this->num($wall['thickness'] ?? 0.2, 'سماكة الجدار', 0.05, 1);

        $openings = is_array($wall['openings'] ?? null) ? $wall['openings'] : [];
        if (count($openings) > 50) {
            throw new InvalidArgumentException('عدد الفتحات في الجدار الواحد يتجاوز الحد المسموح (50).');
        }
        $out = [];
        $intervals = [];
        foreach ($openings as $opening) {
            if (!is_array($opening)) {
                throw new InvalidArgumentException('بيانات فتحة غير صالحة في المخطط.');
            }
            $type = (string) ($opening['type'] ?? '');
            if (!in_array($type, ['door', 'window'], true)) {
                throw new InvalidArgumentException('نوع الفتحة يجب أن يكون باباً أو نافذة.');
            }
            $offset = $this->num($opening['offset'] ?? null, 'موضع الفتحة على الجدار', 0, self::MAX_COORD);
            $width = $this->num($opening['width'] ?? null, 'عرض الفتحة', 0.3, self::MAX_COORD);
            $oHeight = $this->num($opening['height'] ?? null, 'ارتفاع الفتحة', 0.3, 20);
            $sill = $type === 'door' ? 0.0 : $this->num($opening['sill_height'] ?? 0.9, 'ارتفاع بداية الفتحة', 0, 20);
            if ($offset + $width > $length + self::EPS) {
                throw new InvalidArgumentException('الفتحة خارج امتداد جدارها: الموضع + العرض أكبر من طول الجدار (' . round($length, 2) . ' م).');
            }
            if ($sill + $oHeight > $height + self::EPS) {
                throw new InvalidArgumentException('ارتفاع الفتحة مع بدايتها يتجاوز ارتفاع الجدار (' . $height . ' م).');
            }
            foreach ($intervals as [$start, $end]) {
                if ($offset < $end - self::EPS && $offset + $width > $start + self::EPS) {
                    throw new InvalidArgumentException('فتحتان متداخلتان على الجدار نفسه؛ حرّك إحداهما.');
                }
            }
            $intervals[] = [$offset, $offset + $width];
            $out[] = [
                'id' => $this->id($opening['id'] ?? null, $ids, 'الفتحة'),
                'type' => $type,
                'offset' => $offset,
                'width' => $width,
                'height' => $oHeight,
                'sill_height' => $sill,
            ];
        }

        return [
            'id' => $id, 'x1' => $x1, 'y1' => $y1, 'x2' => $x2, 'y2' => $y2,
            'height' => $height, 'thickness' => $thickness, 'openings' => $out,
        ];
    }

    /** @param array<string,mixed> $room @param array<string,bool> $ids @return array<string,mixed> */
    private function room(array $room, array &$ids): array
    {
        $out = [
            'id' => $this->id($room['id'] ?? null, $ids, 'الغرفة'),
            'name' => $this->name($room['name'] ?? 'غرفة', 'اسم الغرفة'),
            'x' => $this->num($room['x'] ?? null, 'موضع الغرفة', -self::MAX_COORD, self::MAX_COORD),
            'y' => $this->num($room['y'] ?? null, 'موضع الغرفة', -self::MAX_COORD, self::MAX_COORD),
            'width' => $this->num($room['width'] ?? null, 'عرض الغرفة', 0.5, 200),
            'depth' => $this->num($room['depth'] ?? null, 'عمق الغرفة', 0.5, 200),
            'height' => $this->num($room['height'] ?? 3.2, 'ارتفاع الغرفة', 0.5, 20),
        ];
        // Optional room type (schema v3); only emitted when present and valid,
        // so v1/v2 room shape is unchanged.
        if (array_key_exists('type', $room) && $room['type'] !== null && $room['type'] !== '') {
            $type = is_string($room['type']) ? trim($room['type']) : '';
            if (!in_array($type, self::ROOM_TYPES, true)) {
                throw new InvalidArgumentException('نوع غرفة غير معروف في المخطط: ' . ($type === '' ? '(فارغ)' : $type));
            }
            $out['type'] = $type;
        }
        // Optional editor lock; only emitted when true so v1 room shape is unchanged.
        if (array_key_exists('locked', $room)) {
            if (!is_bool($room['locked'])) {
                throw new InvalidArgumentException('حالة قفل الغرفة يجب أن تكون قيمة منطقية (locked).');
            }
            if ($room['locked']) {
                $out['locked'] = true;
            }
        }
        return $out;
    }

    /**
     * One furniture item (schema v2): {id,type,x,y,width,depth,rotation,locked,label}.
     * x,y is the top-left corner in meters before rotation; rotation is degrees
     * clockwise around the item center (0-359). Schema v3 adds optional
     * catalog_key (market catalog key, safe pattern) and room_id (must reference
     * a room on the same floor); both are only emitted when present.
     *
     * @param array<string,mixed> $item @param array<string,bool> $ids
     * @param array<string,bool> $roomIds room ids on this floor
     * @return array<string,mixed>
     */
    private function furniture(array $item, array &$ids, array $roomIds = []): array
    {
        $type = is_string($item['type'] ?? null) ? trim($item['type']) : '';
        if (!in_array($type, self::FURNITURE_TYPES, true)) {
            throw new InvalidArgumentException('نوع أثاث غير معروف في المخطط: ' . ($type === '' ? '(فارغ)' : $type));
        }
        $locked = $item['locked'] ?? false;
        if (!is_bool($locked)) {
            throw new InvalidArgumentException('حالة قفل عنصر الأثاث يجب أن تكون قيمة منطقية (locked).');
        }
        $label = $item['label'] ?? '';
        if (!is_string($label) || mb_strlen(trim($label)) > 80) {
            throw new InvalidArgumentException('تسمية عنصر الأثاث غير صالحة (80 حرفاً كحد أقصى).');
        }
        $rotation = $item['rotation'] ?? 0;
        if (!is_numeric($rotation) || !is_finite((float) $rotation) || (float) $rotation < 0 || (float) $rotation >= 360) {
            throw new InvalidArgumentException('زاوية تدوير عنصر الأثاث خارج الحدود المنطقية (0 إلى 359 درجة).');
        }
        $out = [
            'id' => $this->id($item['id'] ?? null, $ids, 'عنصر الأثاث'),
            'type' => $type,
            'x' => $this->num($item['x'] ?? null, 'موضع عنصر الأثاث', -self::MAX_COORD, self::MAX_COORD),
            'y' => $this->num($item['y'] ?? null, 'موضع عنصر الأثاث', -self::MAX_COORD, self::MAX_COORD),
            'width' => $this->num($item['width'] ?? null, 'عرض عنصر الأثاث', 0.2, 20),
            'depth' => $this->num($item['depth'] ?? null, 'عمق عنصر الأثاث', 0.2, 20),
            'rotation' => round((float) $rotation, 3),
            'locked' => $locked,
            'label' => trim($label),
        ];
        if (array_key_exists('catalog_key', $item) && $item['catalog_key'] !== null && $item['catalog_key'] !== '') {
            $catalogKey = is_string($item['catalog_key']) ? trim($item['catalog_key']) : '';
            if (preg_match(self::CATALOG_KEY_PATTERN, $catalogKey) !== 1) {
                throw new InvalidArgumentException('مفتاح كتالوج الأثاث غير صالح في المخطط: ' . $catalogKey);
            }
            $out['catalog_key'] = $catalogKey;
        }
        if (array_key_exists('room_id', $item) && $item['room_id'] !== null && $item['room_id'] !== '') {
            $roomId = is_string($item['room_id']) ? trim($item['room_id']) : '';
            if ($roomId === '' || mb_strlen($roomId) > 64 || preg_match('/^[A-Za-z0-9_\-]+$/', $roomId) !== 1) {
                throw new InvalidArgumentException('معرف غرفة عنصر الأثاث غير صالح في المخطط.');
            }
            if ($roomIds !== [] && !isset($roomIds[$roomId])) {
                throw new InvalidArgumentException('عنصر الأثاث يشير إلى غرفة غير موجودة في طابقه: ' . $roomId);
            }
            $out['room_id'] = $roomId;
        }
        return $out;
    }

    /** @param array<string,bool> $ids */
    private function id(mixed $value, array &$ids, string $label): string
    {
        $id = is_string($value) ? trim($value) : '';
        if ($id === '' || mb_strlen($id) > 64 || preg_match('/^[A-Za-z0-9_\-]+$/', $id) !== 1) {
            throw new InvalidArgumentException('معرف ' . $label . ' غير صالح في المخطط.');
        }
        if (isset($ids[$id])) {
            throw new InvalidArgumentException('معرف مكرر في المخطط: ' . $id);
        }
        $ids[$id] = true;
        return $id;
    }

    private function name(mixed $value, string $label, bool $allowEmpty = false): string
    {
        $name = is_string($value) ? trim($value) : '';
        if (($name === '' && !$allowEmpty) || mb_strlen($name) > 120) {
            throw new InvalidArgumentException($label . ' غير صالح (مطلوب، 120 حرفاً كحد أقصى).');
        }
        return $name;
    }

    private function num(mixed $value, string $label, float $min, float $max): float
    {
        if (!is_numeric($value)) {
            throw new InvalidArgumentException($label . ' يجب أن يكون رقماً بالمتر.');
        }
        $number = (float) $value;
        if (!is_finite($number) || $number < $min || $number > $max) {
            throw new InvalidArgumentException($label . ' خارج الحدود المنطقية (' . $min . ' إلى ' . $max . ' م).');
        }
        return round($number, 3);
    }
}
