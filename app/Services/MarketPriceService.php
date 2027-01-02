<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\MarketCatalog;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Market prices for builder v3 «ابنِ بيتك»: documented Sanaa seed prices,
 * the furniture catalog shown in the builder, and a cautious internet
 * refresh for cement/steel only.
 *
 * Honesty rules (docs/BUILDER-V3-PLAN.md §6): every seed price carries its
 * source and date; items without a documented Yemeni price (sand, small
 * furniture pieces) are NOT invented — sand is absent from the catalog and
 * small furniture is defined with price = null («ضمن التشطيب» / excluded
 * from the total with a note in FinalPriceService). Tile is seeded for
 * display/future use only: the per-m² finishing package already includes
 * tile, paint, doors and basic electrical/plumbing, so the price engine
 * never adds tile separately (that would double-count).
 */
final class MarketPriceService
{
    /**
     * The only URL the internet refresh may fetch (SSRF allowlist, fixed in
     * code — never taken from request input). Mirror page of the Facebook
     * bulletins of «الأول في البناء والتشييد» (Sanaa steel/cement posts).
     */
    public const SOURCE_KEY = 'findglocal_awal';
    public const SOURCE_URL = 'https://www.findglocal.com/YE/Sanaa/1664092883867847/%D8%A7%D9%84%D8%A3%D9%88%D9%84-%D9%81%D9%8A-%D8%A7%D9%84%D8%A8%D9%86%D8%A7%D8%A1-%D9%88%D8%A7%D9%84%D8%AA%D8%B4%D9%8A%D9%8A%D8%AF';
    public const SOURCE_NAME = 'الأول في البناء والتشييد (عبر findglocal)';

    private const FETCH_TIMEOUT_SECONDS = 12;
    private const FETCH_MAX_BYTES = 2_000_000;
    /** A fetched price jumping more than this vs the documented one is quarantined, not published. */
    private const MAX_JUMP_RATIO = 0.30;
    /** Plausible Sanaa ranges (YER) for fetched values; outside => quarantine. */
    private const PLAUSIBLE_RANGES = [
        'cement_bag' => [1500.0, 9000.0],
        'steel_ton' => [150000.0, 900000.0],
    ];

    /**
     * Documented seed (Sanaa, YER). Sources/dates as researched 2026-12/2027-01:
     * - cement/steel: «الأول في البناء والتشييد» bulletins via findglocal.
     * - block/finishing/tile: baytconcrete.com (بيت الخرسانة، صنعاء).
     * - aluminum windows: Sanaa listing dated 2026-08-04.
     * - furniture: متجر الأسطورة (legendfurniture.madad-int.com), no publish
     *   date on the store; fetched 2027-01-01 and labeled as such.
     * No sand_m3: no recent documented Sanaa price was found, so none is seeded.
     *
     * @var array<int,array<string,mixed>>
     */
    private const SEED = [
        [
            'item_key' => 'cement_bag', 'category' => 'materials',
            'title_ar' => 'كيس إسمنت الوطنية الأخضر', 'unit_ar' => 'كيس',
            'price' => 4150.0, 'source_name' => self::SOURCE_NAME,
            'source_url' => self::SOURCE_URL, 'price_date' => '2026-12-15',
            'note' => 'إسمنت الوطنية الأخضر في نشرة صنعاء.',
        ],
        [
            'item_key' => 'steel_ton', 'category' => 'materials',
            'title_ar' => 'طن حديد تسليح تركي 12–18مم', 'unit_ar' => 'طن',
            'price' => 406000.0, 'source_name' => self::SOURCE_NAME,
            'source_url' => self::SOURCE_URL, 'price_date' => '2026-12-19',
            'note' => 'بداية نطاق النشرة 406–409 ألف ر.ي للطن (تركي 12–18مم، صنعاء).',
        ],
        [
            'item_key' => 'block_piece', 'category' => 'materials',
            'title_ar' => 'بلوكة خرسانية 20سم', 'unit_ar' => 'حبة',
            'price' => 300.0, 'source_name' => 'بيت الخرسانة (baytconcrete.com)',
            'source_url' => 'https://baytconcrete.com/blog/construction-materials-prices-yemen-today-2026',
            'price_date' => '2025-12-26',
            'note' => 'بلك سمطي مقاس 20 في صنعاء.',
        ],
        [
            'item_key' => 'aluminum_window_m2', 'category' => 'materials',
            'title_ar' => 'نوافذ ألمنيوم', 'unit_ar' => 'م²',
            'price' => 37000.0, 'source_name' => 'منشور أسعار ألمنيوم — صنعاء',
            'source_url' => null, 'price_date' => '2026-08-04',
            'note' => 'سعر متر شبابيك الألمنيوم في صنعاء؛ يُحسب بمساحة فتحات النوافذ.',
        ],
        [
            'item_key' => 'tile_m2', 'category' => 'materials',
            'title_ar' => 'بلاط سيراميك', 'unit_ar' => 'م²',
            'price' => 3250.0, 'source_name' => 'بيت الخرسانة (baytconcrete.com)',
            'source_url' => null, 'price_date' => '2026-07-25',
            'note' => 'منتصف نطاق 3000–3500 ر.ي/م². للعرض والمستقبل فقط: باقة التشطيب بالمتر تشمل البلاط، فلا يُحسب منفصلاً في السعر النهائي حتى لا يتضاعف.',
        ],
        [
            'item_key' => 'finishing_economic_m2', 'category' => 'finishing',
            'title_ar' => 'تشطيب اقتصادي', 'unit_ar' => 'م² مسطح',
            'price' => 110000.0, 'source_name' => 'بيت الخرسانة (baytconcrete.com)',
            'source_url' => null, 'price_date' => '2026-01-09',
            'note' => 'يبدأ من 110,000 ر.ي/م². يشمل البلاط والدهان والأبواب والكهرباء والسباكة الأساسية.',
        ],
        [
            'item_key' => 'finishing_medium_m2', 'category' => 'finishing',
            'title_ar' => 'تشطيب متوسط', 'unit_ar' => 'م² مسطح',
            'price' => 135000.0, 'source_name' => 'بيت الخرسانة (baytconcrete.com)',
            'source_url' => null, 'price_date' => '2026-01-09',
            'note' => 'منتصف نطاق 120,000–150,000 ر.ي/م². يشمل البلاط والدهان والأبواب والكهرباء والسباكة الأساسية.',
        ],
        [
            'item_key' => 'finishing_luxury_m2', 'category' => 'finishing',
            'title_ar' => 'تشطيب فاخر', 'unit_ar' => 'م² مسطح',
            'price' => 150000.0, 'source_name' => 'بيت الخرسانة (baytconcrete.com)',
            'source_url' => null, 'price_date' => '2026-01-09',
            'note' => 'يبدأ من 150,000 ر.ي/م². يشمل البلاط والدهان والأبواب والكهرباء والسباكة الأساسية.',
        ],
        // Furniture — متجر الأسطورة, no publish date; fetched 2027-01-01.
        [
            'item_key' => 'sofa_3', 'category' => 'furniture',
            'title_ar' => 'كنبة ثلاثية', 'unit_ar' => 'قطعة',
            'price' => 280000.0, 'source_name' => 'متجر الأسطورة للأثاث (legendfurniture.madad-int.com)',
            'source_url' => null, 'price_date' => '2027-01-01',
            'note' => 'بلا تاريخ نشر في المتجر؛ جُلب السعر بتاريخ 2027-01-01.',
        ],
        [
            'item_key' => 'sofa_leather', 'category' => 'furniture',
            'title_ar' => 'كنبة جلد', 'unit_ar' => 'قطعة',
            'price' => 450000.0, 'source_name' => 'متجر الأسطورة للأثاث (legendfurniture.madad-int.com)',
            'source_url' => null, 'price_date' => '2027-01-01',
            'note' => 'بلا تاريخ نشر في المتجر؛ جُلب السعر بتاريخ 2027-01-01.',
        ],
        [
            'item_key' => 'bedroom_set', 'category' => 'furniture',
            'title_ar' => 'غرفة نوم متكاملة', 'unit_ar' => 'طقم',
            'price' => 850000.0, 'source_name' => 'متجر الأسطورة للأثاث (legendfurniture.madad-int.com)',
            'source_url' => null, 'price_date' => '2027-01-01',
            'note' => 'بلا تاريخ نشر في المتجر؛ جُلب السعر بتاريخ 2027-01-01.',
        ],
        [
            'item_key' => 'dining_set', 'category' => 'furniture',
            'title_ar' => 'طقم سفرة', 'unit_ar' => 'طقم',
            'price' => 480000.0, 'source_name' => 'متجر الأسطورة للأثاث (legendfurniture.madad-int.com)',
            'source_url' => null, 'price_date' => '2027-01-01',
            'note' => 'بلا تاريخ نشر في المتجر؛ جُلب السعر بتاريخ 2027-01-01.',
        ],
        [
            'item_key' => 'bed_single', 'category' => 'furniture',
            'title_ar' => 'سرير', 'unit_ar' => 'قطعة',
            'price' => 210000.0, 'source_name' => 'متجر الأسطورة للأثاث (legendfurniture.madad-int.com)',
            'source_url' => null, 'price_date' => '2027-01-01',
            'note' => 'بلا تاريخ نشر في المتجر؛ جُلب السعر بتاريخ 2027-01-01.',
        ],
        [
            'item_key' => 'rug', 'category' => 'furniture',
            'title_ar' => 'سجادة', 'unit_ar' => 'قطعة',
            'price' => 120000.0, 'source_name' => 'متجر الأسطورة للأثاث (legendfurniture.madad-int.com)',
            'source_url' => null, 'price_date' => '2027-01-01',
            'note' => 'بلا تاريخ نشر في المتجر؛ جُلب السعر بتاريخ 2027-01-01.',
        ],
        [
            'item_key' => 'curtains', 'category' => 'furniture',
            'title_ar' => 'ستائر', 'unit_ar' => 'طقم',
            'price' => 45000.0, 'source_name' => 'متجر الأسطورة للأثاث (legendfurniture.madad-int.com)',
            'source_url' => null, 'price_date' => '2027-01-01',
            'note' => 'بلا تاريخ نشر في المتجر؛ جُلب السعر بتاريخ 2027-01-01. لا نوع أثاث مقابل لها في مخطط v3، فهي في كتالوج السوق للعرض ولا تظهر في مكتبة أثاث الباني.',
        ],
    ];

    /**
     * Inserts any missing seed rows; never overwrites an existing price.
     * Returns how many rows were inserted.
     */
    public static function ensureSeeded(PDO $pdo): int
    {
        $catalog = new MarketCatalog($pdo);
        $inserted = 0;
        foreach (self::SEED as $item) {
            if ($catalog->insertIfMissing($item + ['currency' => 'YER', 'region' => 'صنعاء'])) {
                $inserted++;
            }
        }
        return $inserted;
    }

    /**
     * Active catalog keyed by item_key (seeding first so a fresh database
     * still prices correctly).
     *
     * @return array<string,array<string,mixed>>
     */
    public static function catalog(PDO $pdo): array
    {
        self::ensureSeeded($pdo);
        return (new MarketCatalog($pdo))->allActive();
    }

    /**
     * Builder furniture library. `type` is one of PlanValidator's 13 furniture
     * types, `rooms` are PlanValidator room types the piece suits, width/depth
     * are planning footprints in meters. Priced entries take their price from
     * the same SEED above (single source); pieces without a documented price
     * carry price = null and are shown as «ضمن التشطيب» / excluded from the
     * final price with a note — never an invented number. Curtains are in the
     * market catalog but have no furniture type, so they are not listed here.
     *
     * When $catalogPrices (live catalog) is given, priced entries use its
     * current price instead of the seed value.
     *
     * @param array<string,array<string,mixed>>|null $catalogPrices
     * @return array<int,array{key:string,title:string,type:string,width:float,depth:float,rooms:string[],price:?float,price_note:string}>
     */
    public static function furnitureCatalog(?array $catalogPrices = null): array
    {
        $seedPrices = [];
        foreach (self::SEED as $item) {
            $seedPrices[(string) $item['item_key']] = (float) $item['price'];
        }
        foreach ($catalogPrices ?? [] as $key => $item) {
            if (is_array($item) && is_numeric($item['price'] ?? null)) {
                $seedPrices[(string) $key] = (float) $item['price'];
            }
        }
        $priced = static fn (string $key): ?float => $seedPrices[$key] ?? null;
        $unpricedNote = 'غير مسعّرة — ضمن التشطيب أو تُستبعد من السعر النهائي مع تنبيه';

        return [
            ['key' => 'sofa_3', 'title' => 'كنبة ثلاثية', 'type' => 'sofa', 'width' => 2.2, 'depth' => 0.9,
             'rooms' => ['majlis', 'living', 'hall'], 'price' => $priced('sofa_3'), 'price_note' => ''],
            ['key' => 'sofa_leather', 'title' => 'كنبة جلد', 'type' => 'sofa', 'width' => 2.2, 'depth' => 0.9,
             'rooms' => ['majlis', 'living', 'office'], 'price' => $priced('sofa_leather'), 'price_note' => ''],
            ['key' => 'armchair', 'title' => 'كرسي مفرد', 'type' => 'armchair', 'width' => 0.9, 'depth' => 0.9,
             'rooms' => ['majlis', 'living', 'bedroom', 'office'], 'price' => null, 'price_note' => $unpricedNote],
            ['key' => 'bedroom_set', 'title' => 'غرفة نوم متكاملة', 'type' => 'bed', 'width' => 1.8, 'depth' => 2.1,
             'rooms' => ['bedroom'], 'price' => $priced('bedroom_set'), 'price_note' => 'طقم متكامل؛ البصمة بصمة السرير'],
            ['key' => 'bed_single', 'title' => 'سرير', 'type' => 'bed', 'width' => 1.0, 'depth' => 2.0,
             'rooms' => ['bedroom', 'children'], 'price' => $priced('bed_single'), 'price_note' => ''],
            ['key' => 'dining_set', 'title' => 'طقم سفرة', 'type' => 'dining_table', 'width' => 1.6, 'depth' => 0.9,
             'rooms' => ['living', 'kitchen', 'hall'], 'price' => $priced('dining_set'), 'price_note' => ''],
            ['key' => 'rug', 'title' => 'سجادة', 'type' => 'rug', 'width' => 2.3, 'depth' => 1.6,
             'rooms' => ['majlis', 'living', 'bedroom', 'children', 'hall'], 'price' => $priced('rug'), 'price_note' => ''],
            ['key' => 'coffee_table', 'title' => 'طاولة قهوة', 'type' => 'table', 'width' => 1.2, 'depth' => 0.6,
             'rooms' => ['majlis', 'living', 'hall'], 'price' => null, 'price_note' => $unpricedNote],
            ['key' => 'desk', 'title' => 'مكتب', 'type' => 'desk', 'width' => 1.2, 'depth' => 0.6,
             'rooms' => ['office', 'children', 'bedroom'], 'price' => null, 'price_note' => $unpricedNote],
            ['key' => 'wardrobe', 'title' => 'خزانة ملابس', 'type' => 'wardrobe', 'width' => 1.8, 'depth' => 0.6,
             'rooms' => ['bedroom', 'children', 'storage'], 'price' => null, 'price_note' => $unpricedNote],
            ['key' => 'kitchen_counter', 'title' => 'كاونتر مطبخ', 'type' => 'kitchen_counter', 'width' => 3.0, 'depth' => 0.6,
             'rooms' => ['kitchen'], 'price' => null, 'price_note' => $unpricedNote],
            ['key' => 'bathroom_fixture', 'title' => 'تجهيز حمام', 'type' => 'bathroom_fixture', 'width' => 1.5, 'depth' => 0.6,
             'rooms' => ['bathroom', 'laundry'], 'price' => null, 'price_note' => $unpricedNote],
            ['key' => 'tv_unit', 'title' => 'وحدة تلفاز', 'type' => 'tv_unit', 'width' => 1.8, 'depth' => 0.45,
             'rooms' => ['living', 'majlis', 'bedroom'], 'price' => null, 'price_note' => $unpricedNote],
            ['key' => 'chair', 'title' => 'كرسي', 'type' => 'chair', 'width' => 0.45, 'depth' => 0.45,
             'rooms' => ['kitchen', 'office', 'balcony', 'hall'], 'price' => null, 'price_note' => $unpricedNote],
        ];
    }

    /**
     * Pure parser for the findglocal mirror page text/HTML. Extracts only the
     * Sanaa-section prices for cement (الوطنية الأخضر) and Turkish rebar,
     * each with the bulletin date found before it. Anything ambiguous is
     * simply absent from the result — the caller keeps the old price.
     *
     * @return array<string,array{price:float,price_date:?string}>
     */
    public static function parseSourceHtml(string $html): array
    {
        $text = self::htmlToText($html);
        if (!str_contains($text, 'صنعاء')) {
            return [];
        }
        $out = [];

        // Cement: «أسمنت الوطنية الأخضر … السعر باليمني: 4,600»
        if (preg_match_all(
            '/الوطنية\s+الأخضر.{0,120}?السعر\s+بال?يمني\s*:?\s*([0-9][0-9,]*(?:\.[0-9]+)?)(\s*ألف)?/su',
            $text,
            $matches,
            PREG_OFFSET_CAPTURE
        ) > 0) {
            foreach ($matches[0] as $i => $whole) {
                if (!self::inSanaaSection($text, (int) $whole[1])) {
                    continue;
                }
                $price = self::parseAmount($matches[1][$i][0], ($matches[2][$i][0] ?? '') !== '');
                if ($price !== null) {
                    $out['cement_bag'] = [
                        'price' => $price,
                        'price_date' => self::dateBefore($text, (int) $whole[1]),
                    ];
                    break;
                }
            }
        }

        // Steel: «حديد تركي … من مقاس 12 مم إلى مقاس 18 مم السعر باليمني: 406,000»
        if (preg_match_all(
            '/حديد\s+تركي.{0,200}?السعر\s+بال?يمني\s*:?\s*([0-9][0-9,]*(?:\.[0-9]+)?)(\s*ألف)?/su',
            $text,
            $matches,
            PREG_OFFSET_CAPTURE
        ) > 0) {
            foreach ($matches[0] as $i => $whole) {
                if (!self::inSanaaSection($text, (int) $whole[1])) {
                    continue;
                }
                $price = self::parseAmount($matches[1][$i][0], ($matches[2][$i][0] ?? '') !== '');
                if ($price !== null) {
                    $out['steel_ton'] = [
                        'price' => $price,
                        'price_date' => self::dateBefore($text, (int) $whole[1]),
                    ];
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * Fetches the allowlisted source page and applies validated cement/steel
     * prices. Out-of-range values, jumps over 30%, dateless or stale values
     * are quarantined (reported, not published); on any fetch failure the
     * documented prices stay untouched. Every attempt is audit-logged.
     * $fetcher is injectable for tests; production uses the fixed URL only.
     *
     * @param null|callable(string):string $fetcher
     * @return array{ok:bool,message:string,updated:int,updated_keys:string[],quarantined:array<int,array{key:string,reason:string,price:?float}>}
     */
    public static function updateFromInternet(PDO $pdo, ?callable $fetcher = null): array
    {
        self::ensureSeeded($pdo);
        $catalog = new MarketCatalog($pdo);
        try {
            $html = $fetcher !== null ? (string) $fetcher(self::SOURCE_URL) : self::fetchSourcePage();
        } catch (Throwable $e) {
            $message = 'تعذر جلب أسعار السوق من الإنترنت (' . $e->getMessage() . ')؛ بقيت الأسعار الموثقة كما هي.';
            $catalog->recordRun(self::SOURCE_KEY, 'failed', $message, 0);
            return ['ok' => false, 'message' => $message, 'updated' => 0, 'updated_keys' => [], 'quarantined' => []];
        }

        $parsed = self::parseSourceHtml($html);
        if ($parsed === []) {
            $message = 'لم يُعثر على أسعار صنعاء قابلة للقراءة بثقة في صفحة المصدر؛ بقيت الأسعار الموثقة كما هي.';
            $catalog->recordRun(self::SOURCE_KEY, 'failed', $message, 0);
            return ['ok' => false, 'message' => $message, 'updated' => 0, 'updated_keys' => [], 'quarantined' => []];
        }

        $updatedKeys = [];
        $quarantined = [];
        foreach ($parsed as $key => $found) {
            $price = (float) $found['price'];
            $priceDate = $found['price_date'];
            $current = $catalog->find($key);
            if ($current === null) {
                $quarantined[] = ['key' => $key, 'reason' => 'الصنف غير موجود في الكتالوج', 'price' => $price];
                continue;
            }
            if ($priceDate === null) {
                $quarantined[] = ['key' => $key, 'reason' => 'لا تاريخ موثق في النشرة', 'price' => $price];
                continue;
            }
            if ($priceDate > date('Y-m-d')) {
                $quarantined[] = ['key' => $key, 'reason' => 'تاريخ النشرة في المستقبل (' . $priceDate . ')', 'price' => $price];
                continue;
            }
            $currentDate = (string) ($current['price_date'] ?? '');
            if ($currentDate !== '' && $priceDate < $currentDate) {
                $quarantined[] = ['key' => $key, 'reason' => 'نشرة أقدم من السعر الموثق الحالي (' . $currentDate . ')', 'price' => $price];
                continue;
            }
            [$min, $max] = self::PLAUSIBLE_RANGES[$key] ?? [0.0, PHP_FLOAT_MAX];
            if ($price < $min || $price > $max) {
                $quarantined[] = ['key' => $key, 'reason' => 'خارج النطاق المعقول لصنعاء', 'price' => $price];
                continue;
            }
            $oldPrice = (float) $current['price'];
            if ($oldPrice > 0 && abs($price - $oldPrice) / $oldPrice > self::MAX_JUMP_RATIO) {
                $quarantined[] = ['key' => $key, 'reason' => 'قفزة أكبر من 30% عن آخر سعر موثق — تحتاج مراجعة إدارية', 'price' => $price];
                continue;
            }
            if ($catalog->upsertPrice($key, $price, self::SOURCE_NAME, self::SOURCE_URL, $priceDate)) {
                $updatedKeys[] = $key;
            }
        }

        $status = $updatedKeys !== [] ? ($quarantined !== [] ? 'partial' : 'success')
            : ($quarantined !== [] ? 'quarantined' : 'no_change');
        $message = $updatedKeys !== []
            ? 'حُدّثت أسعار: ' . implode('، ', $updatedKeys) . ' من نشرات صنعاء الموثقة.'
            : 'لا أسعار جديدة قابلة للنشر؛ بقيت الأسعار الموثقة كما هي.';
        if ($quarantined !== []) {
            $message .= ' وحُجرت قيم للمراجعة: ' . implode('، ', array_column($quarantined, 'key')) . '.';
        }
        $catalog->recordRun(self::SOURCE_KEY, $status, $message, count($updatedKeys));

        return [
            'ok' => $updatedKeys !== [] || $quarantined === [],
            'message' => $message,
            'updated' => count($updatedKeys),
            'updated_keys' => $updatedKeys,
            'quarantined' => $quarantined,
        ];
    }

    /**
     * Fetches the fixed allowlisted page with a short timeout, a size cap and
     * an honest user agent. Throws RuntimeException on any failure.
     */
    private static function fetchSourcePage(): string
    {
        $host = (string) parse_url(self::SOURCE_URL, PHP_URL_HOST);
        if ($host !== 'www.findglocal.com' || !str_starts_with(self::SOURCE_URL, 'https://')) {
            throw new RuntimeException('رابط المصدر خارج القائمة البيضاء');
        }
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => self::FETCH_TIMEOUT_SECONDS,
                'follow_location' => 0,
                'ignore_errors' => false,
                'header' => "User-Agent: Bunyan/3.0 (market price check; +https://www.findglocal.com)\r\n"
                    . "Accept: text/html\r\n",
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $stream = @fopen(self::SOURCE_URL, 'rb', false, $context);
        if ($stream === false) {
            throw new RuntimeException('فشل الاتصال بالمصدر');
        }
        try {
            $html = stream_get_contents($stream, self::FETCH_MAX_BYTES + 1);
        } finally {
            fclose($stream);
        }
        if (!is_string($html) || $html === '') {
            throw new RuntimeException('رد فارغ من المصدر');
        }
        if (strlen($html) > self::FETCH_MAX_BYTES) {
            throw new RuntimeException('حجم صفحة المصدر أكبر من الحد المسموح');
        }
        return $html;
    }

    private static function htmlToText(string $html): string
    {
        $text = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/si', ' ', $html) ?? $html;
        $text = preg_replace('/<[^>]+>/', "\n", $text) ?? $text;
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Normalize Arabic-Indic digits so the numeric patterns stay simple.
        $text = strtr($text, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '٬' => ',', '،' => ',',
        ]);
        return preg_replace('/[ \t]+/', ' ', $text) ?? $text;
    }

    /**
     * True when the nearest city heading before $offset is صنعاء (bulletins
     * list صنعاء first, then ذمار/إب/تعز/عدن with different prices — the
     * two-currency trap in docs §6). With no city heading at all, reject.
     */
    private static function inSanaaSection(string $text, int $offset): bool
    {
        $window = substr($text, max(0, $offset - 4000), min(4000, $offset));
        $lastSanaa = strrpos($window, 'صنعاء');
        if ($lastSanaa === false) {
            return false;
        }
        foreach (['ذمار', 'إب', 'تعز', 'عدن', 'حضرموت'] as $city) {
            $pos = strrpos($window, $city);
            if ($pos !== false && $pos > $lastSanaa) {
                return false;
            }
        }
        return true;
    }

    /** Last bulletin date (YYYY/MM/DD, YYYY-MM-DD or DD/MM/YYYY) before $offset. */
    private static function dateBefore(string $text, int $offset): ?string
    {
        $window = substr($text, max(0, $offset - 4000), min(4000, $offset));
        $found = null;
        if (preg_match_all('/\b(20\d{2})[\/\-](\d{1,2})[\/\-](\d{1,2})\b/', $window, $m) > 0) {
            $last = count($m[0]) - 1;
            $found = self::validDate((int) $m[1][$last], (int) $m[2][$last], (int) $m[3][$last]);
        }
        if (preg_match_all('/\b(\d{1,2})[\/\-](\d{1,2})[\/\-](20\d{2})\b/', $window, $m) > 0) {
            $last = count($m[0]) - 1;
            $candidate = self::validDate((int) $m[3][$last], (int) $m[2][$last], (int) $m[1][$last]);
            // Whichever form appears later in the text wins.
            if ($candidate !== null && ($found === null
                || strrpos($window, $m[0][$last]) > strrpos($window, str_replace('-', '/', (string) $found)))) {
                $found = $candidate;
            }
        }
        return $found;
    }

    private static function validDate(int $year, int $month, int $day): ?string
    {
        return checkdate($month, $day, $year)
            ? sprintf('%04d-%02d-%02d', $year, $month, $day)
            : null;
    }

    /** «4,600 ألف» => 4600 (already full); «406 ألف» => 406000; «4.6 ألف» => 4600. */
    private static function parseAmount(string $raw, bool $hasThousandWord): ?float
    {
        $value = (float) str_replace(',', '', $raw);
        if ($value <= 0) {
            return null;
        }
        if ($hasThousandWord && $value < 1000) {
            $value *= 1000;
        }
        return $value;
    }
}
