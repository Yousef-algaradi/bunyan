<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Journey;
use InvalidArgumentException;

/**
 * Local design catalog for journey customization: harmonious palettes and
 * the allowed finish/furniture/door/window/floor options (Arabic labels).
 * No external assets; everything is plain data for offline use.
 */
final class DesignCatalog
{
    /** @return array<int,array<string,string>> */
    public static function palettes(): array
    {
        return [
            [
                'key' => 'bunyan', 'title' => 'هُوية بُنيان',
                'interior' => '#F3EFE6', 'exterior' => '#E8DFCE',
                'floor_material' => 'wood_light', 'finish_style' => 'modern',
                'furniture_style' => 'modern', 'door_style' => 'wood', 'window_style' => 'dark_frame',
                'description' => 'أخضر بُنيان العميق مع ذهبي دافئ وكريمي هادئ؛ الهوية الرسمية للمشروع.',
            ],
            [
                'key' => 'warm_sand', 'title' => 'رمال دافئة',
                'interior' => '#F6EBDD', 'exterior' => '#E4CDA7',
                'floor_material' => 'wood_warm', 'finish_style' => 'classic',
                'furniture_style' => 'classic', 'door_style' => 'wood_carved', 'window_style' => 'wood_frame',
                'description' => 'درجات رملية وخشب دافئ تناسب المجالس والبيوت ذات الطابع التقليدي.',
            ],
            [
                'key' => 'olive_stone', 'title' => 'زيتوني وحجر',
                'interior' => '#EEF0E4', 'exterior' => '#CFC9B4',
                'floor_material' => 'stone', 'finish_style' => 'rustic',
                'furniture_style' => 'rustic', 'door_style' => 'wood_dark', 'window_style' => 'dark_frame',
                'description' => 'أخضر زيتوني خفيف مع حجر طبيعي وإحساس ريفي متين.',
            ],
            [
                'key' => 'coastal_light', 'title' => 'ساحلي مضيء',
                'interior' => '#F2F6F7', 'exterior' => '#DCE9EC',
                'floor_material' => 'tile_light', 'finish_style' => 'minimal',
                'furniture_style' => 'minimal', 'door_style' => 'white', 'window_style' => 'white_frame',
                'description' => 'أبيض مزرقّ فاتح يعكس الضوء ويمنح الغرف الصغيرة إحساساً بالاتساع.',
            ],
        ];
    }

    /** @return array<string,mixed>|null */
    public static function palette(string $key): ?array
    {
        foreach (self::palettes() as $palette) {
            if ($palette['key'] === $key) {
                return $palette;
            }
        }
        return null;
    }

    /** @return array<string,array<string,string>> option group => (key => Arabic title) */
    public static function options(): array
    {
        $palettes = [];
        foreach (self::palettes() as $palette) {
            $palettes[$palette['key']] = $palette['title'];
        }
        return [
            'palettes' => $palettes,
            'floor_materials' => [
                'wood_light' => 'خشب فاتح',
                'wood_warm' => 'خشب دافئ',
                'wood_dark' => 'خشب غامق',
                'tile_light' => 'بلاط فاتح',
                'marble' => 'رخام',
                'stone' => 'حجر طبيعي',
                'carpet' => 'موكيت',
            ],
            'finish_styles' => [
                'modern' => 'حديث',
                'classic' => 'كلاسيكي',
                'minimal' => 'بسيط (مينيمال)',
                'rustic' => 'ريفي',
                'traditional' => 'تقليدي',
            ],
            'furniture_styles' => [
                'modern' => 'حديث',
                'classic' => 'كلاسيكي',
                'minimal' => 'بسيط (مينيمال)',
                'rustic' => 'ريفي',
                'traditional' => 'تقليدي عربي',
            ],
            'door_styles' => [
                'wood' => 'خشبي طبيعي',
                'wood_dark' => 'خشبي غامق',
                'wood_carved' => 'خشبي مزخرف',
                'white' => 'أبيض',
                'glass' => 'زجاجي بإطار',
            ],
            'window_styles' => [
                'dark_frame' => 'إطار غامق',
                'white_frame' => 'إطار أبيض',
                'wood_frame' => 'إطار خشبي',
                'arched' => 'قوسي تقليدي',
            ],
        ];
    }

    /**
     * Cleans and validates customization input. Missing fields fall back to
     * the chosen palette (or the bunyan defaults); an explicitly invalid
     * color or option value is rejected instead of silently stored.
     *
     * @param array<string,mixed> $input
     * @return array<string,string> full customization row fields (without project_id)
     */
    public static function validate(array $input): array
    {
        $options = self::options();
        $paletteKey = isset($input['palette_key']) && trim((string) $input['palette_key']) !== ''
            ? trim((string) $input['palette_key'])
            : Journey::CUSTOMIZATION_DEFAULTS['palette_key'];
        $palette = self::palette($paletteKey);
        if ($palette === null) {
            throw new InvalidArgumentException('لوحة الألوان المختارة غير موجودة في الكتالوج.');
        }

        $out = ['palette_key' => $paletteKey];
        $out['interior_wall_color'] = self::color($input['interior_wall_color'] ?? null, $palette['interior'], 'لون الجدران الداخلية');
        $out['exterior_wall_color'] = self::color($input['exterior_wall_color'] ?? null, $palette['exterior'], 'لون الجدران الخارجية');

        $fields = [
            'floor_material' => 'floor_materials',
            'finish_style' => 'finish_styles',
            'furniture_style' => 'furniture_styles',
            'door_style' => 'door_styles',
            'window_style' => 'window_styles',
        ];
        foreach ($fields as $field => $group) {
            $value = isset($input[$field]) && trim((string) $input[$field]) !== ''
                ? trim((string) $input[$field])
                : $palette[$field];
            if (!isset($options[$group][$value])) {
                throw new InvalidArgumentException('قيمة غير مسموحة في حقل ' . $field . '.');
            }
            $out[$field] = $value;
        }
        return $out;
    }

    private static function color(mixed $value, string $fallback, string $label): string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return strtoupper($fallback);
        }
        $hex = strtoupper(trim((string) $value));
        if (preg_match('/^#([0-9A-F]{3})$/', $hex, $m) === 1) {
            $hex = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
        }
        if (preg_match('/^#[0-9A-F]{6}$/', $hex) !== 1) {
            throw new InvalidArgumentException($label . ' يجب أن يكون لوناً سداسياً صحيحاً مثل #F3EFE6.');
        }
        return $hex;
    }
}
