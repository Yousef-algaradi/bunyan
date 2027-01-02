<?php
declare(strict_types=1);

/**
 * BUNYAN phase 5 integrated acceptance scenario over HTTP.
 *
 * Usage:
 *   php tests/acceptance/phase5-acceptance.php http://127.0.0.1:8095
 *
 * The target must be a FRESH install (empty database) served locally, e.g.
 * with DB_CONNECTION=sqlite pointing at a throwaway file. The scenario:
 * setup admin -> register owner -> project with land -> building/floor/rooms
 * -> 2D plan saved -> 3D page -> material + price -> calculations + BOQ
 * -> budget -> expense + purchase -> stage progress -> analytics
 * -> PDF + Excel downloads -> document upload/download -> activity log
 * -> stranger is forbidden -> CSRF is enforced.
 * Exits non-zero on the first failed check group and prints a count.
 */

$base = rtrim((string) ($argv[1] ?? 'http://127.0.0.1:8095'), '/');
$checks = 0;
$failures = [];

function check(bool $condition, string $label): void
{
    global $checks, $failures;
    $checks++;
    if ($condition) {
        echo "  ok  {$label}\n";
    } else {
        $failures[] = $label;
        echo "FAIL  {$label}\n";
    }
}

final class Client
{
    private string $jar;

    public function __construct(private string $base)
    {
        $this->jar = (string) tempnam(sys_get_temp_dir(), 'bunyan-cookies-');
    }

    /** @param array<string,mixed>|null $data @return array{status:int,body:string,location:string} */
    public function request(string $method, string $path, ?array $data = null): array
    {
        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_TIMEOUT => 60,
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data ?? []);
        }
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $headers = substr($raw, 0, $headerSize);
        $location = '';
        if (preg_match('/^Location:\s*(.+)$/mi', $headers, $m) === 1) {
            $location = trim($m[1]);
        }
        return ['status' => $status, 'body' => substr($raw, $headerSize), 'location' => $location];
    }

    public function csrf(string $path): string
    {
        $page = $this->request('GET', $path);
        if (preg_match('/name="_csrf_token" value="([a-f0-9]+)"/', $page['body'], $m) === 1) {
            return $m[1];
        }
        if (preg_match('/data-csrf="([a-f0-9]+)"/', $page['body'], $m) === 1) {
            return $m[1];
        }
        return '';
    }
}

function idFromLocation(string $location, string $param = 'id'): int
{
    return preg_match('/[?&]' . $param . '=(\d+)/', $location, $m) === 1 ? (int) $m[1] : 0;
}

$admin = new Client($base);
$user = new Client($base);
$stranger = new Client($base);

echo "== health & setup ==\n";
$health = $admin->request('GET', '/health');
$healthData = json_decode($health['body'], true);
check($health['status'] === 200 && ($healthData['status'] ?? '') === 'ok', 'health reports ok without version fingerprint');
check(($healthData['local_assets_ready'] ?? 0) === ($healthData['local_assets_total'] ?? -1), 'all local assets ready (incl. Chart.js)');

$setup = $admin->request('GET', '/setup');
check(str_contains($setup['body'], 'تجهيز'), 'setup page shows migration step');
$csrf = $admin->csrf('/setup');
$r = $admin->request('POST', '/setup', ['_csrf_token' => $csrf, 'action' => 'migrate']);
check(in_array($r['status'], [200, 302], true), 'migration runs from setup');
$csrf = $admin->csrf('/setup');
$r = $admin->request('POST', '/setup', [
    '_csrf_token' => $csrf, 'action' => 'create_admin', 'name' => 'يوسف المدير',
    'email' => 'admin@bunyan.test', 'password' => 'admin-password-123',
    'password_confirmation' => 'admin-password-123',
]);
check($r['status'] === 302 && str_contains($r['location'], '/builder'), 'first admin created and lands in builder');

echo "== register owner ==\n";
$csrf = $user->csrf('/register');
$r = $user->request('POST', '/register', [
    '_csrf_token' => $csrf, 'name' => 'مالك البيت', 'email' => 'owner@bunyan.test',
    'password' => 'owner-password-123', 'password_confirmation' => 'owner-password-123',
]);
check($r['status'] === 302, 'owner registration succeeds');

echo "== project with land ==\n";
$csrf = $user->csrf('/projects/create');
$r = $user->request('POST', '/projects/store', [
    '_csrf_token' => $csrf, 'name' => 'بيت القبول النهائي', 'description' => 'سيناريو قبول متكامل',
    'location' => 'صنعاء', 'land_length' => '20', 'land_width' => '15', 'land_area' => '300',
    'floors_count' => '1', 'building_area' => '180', 'start_date' => '2026-12-01',
    'expected_end_date' => '2027-06-01', 'status' => 'building',
    'budget_amount' => '1000000', 'base_currency' => 'YER',
]);
$projectId = idFromLocation($r['location']);
check($projectId > 0, 'project created with land data');
$show = $user->request('GET', '/projects/show?id=' . $projectId);
check(str_contains($show['body'], 'بيت القبول النهائي'), 'project details page shows the project');

echo "== building, floor, rooms ==\n";
$csrf = $user->csrf('/projects/show?id=' . $projectId);
$user->request('POST', '/projects/structure', [
    '_csrf_token' => $csrf, 'project_id' => $projectId, 'action' => 'building_create',
    'name' => 'المبنى الرئيسي', 'description' => '',
]);
$show = $user->request('GET', '/projects/show?id=' . $projectId);
preg_match('/name="building_id" value="(\d+)"/', $show['body'], $m);
$buildingId = (int) ($m[1] ?? 0);
check($buildingId > 0, 'building created');
$csrf = $user->csrf('/projects/show?id=' . $projectId);
$user->request('POST', '/projects/structure', [
    '_csrf_token' => $csrf, 'project_id' => $projectId, 'action' => 'floor_create',
    'building_id' => $buildingId, 'name' => 'الطابق الأرضي', 'floor_number' => '0',
    'height' => '3.2', 'area' => '180',
]);
$show = $user->request('GET', '/projects/show?id=' . $projectId);
preg_match('/name="floor_id" value="(\d+)"/', $show['body'], $m);
$floorId = (int) ($m[1] ?? 0);
check($floorId > 0, 'floor created');
$csrf = $user->csrf('/projects/show?id=' . $projectId);
$user->request('POST', '/projects/structure', [
    '_csrf_token' => $csrf, 'project_id' => $projectId, 'action' => 'room_create',
    'floor_id' => $floorId, 'name' => 'مجلس', 'length_m' => '5', 'width_m' => '4', 'height_m' => '3.2',
]);
$show = $user->request('GET', '/projects/show?id=' . $projectId);
check(str_contains($show['body'], 'مجلس') && str_contains($show['body'], '20'), 'room created with computed area 20 m2');

echo "== 2D plan ==\n";
$csrf = $user->csrf('/plans?project_id=' . $projectId);
$r = $user->request('POST', '/plans/store', [
    '_csrf_token' => $csrf, 'project_id' => $projectId, 'floor_id' => $floorId, 'name' => 'مخطط الأرضي',
]);
$planId = idFromLocation($r['location']);
check($planId > 0, 'plan created');
$editor = $user->request('GET', '/plans/editor?id=' . $planId);
check(str_contains($editor['body'], 'konva'), '2D editor loads local Konva');
$plan = [
    'schema_version' => 1, 'unit' => 'meter',
    'coordinate_system' => ['origin' => 'top_left', 'x_axis' => 'right', 'y_axis' => 'down'],
    'floors' => [[
        'id' => 'floor_1', 'name' => 'الطابق الأرضي', 'elevation' => 0, 'height' => 3.2,
        'walls' => [
            ['id' => 'wall_1', 'x1' => 0, 'y1' => 0, 'x2' => 10, 'y2' => 0, 'height' => 3.2, 'thickness' => 0.2,
             'openings' => [
                 ['id' => 'door_1', 'type' => 'door', 'offset' => 1, 'width' => 0.9, 'height' => 2.1, 'sill_height' => 0],
                 ['id' => 'window_1', 'type' => 'window', 'offset' => 4, 'width' => 1.5, 'height' => 1.2, 'sill_height' => 0.9],
             ]],
            ['id' => 'wall_2', 'x1' => 10, 'y1' => 0, 'x2' => 10, 'y2' => 8, 'height' => 3.2, 'thickness' => 0.2, 'openings' => []],
        ],
        'rooms' => [['id' => 'room_1', 'name' => 'مجلس', 'x' => 0.2, 'y' => 0.2, 'width' => 5, 'depth' => 4, 'height' => 3.2]],
    ]],
    'dimensions' => [],
];
$csrf = $user->csrf('/plans/editor?id=' . $planId);
$r = $user->request('POST', '/plans/save', [
    '_csrf_token' => $csrf, 'plan_id' => $planId,
    'plan_data' => json_encode($plan, JSON_UNESCAPED_UNICODE),
]);
$saved = json_decode($r['body'], true);
check(($saved['ok'] ?? false) === true && ($saved['version'] ?? 0) >= 2, 'plan saved as a new version');
$data = $user->request('GET', '/plans/data?id=' . $planId);
$planData = json_decode($data['body'], true);
check(($planData['plan']['floors'][0]['walls'][0]['x2'] ?? null) == 10, 'saved plan JSON round-trips dimensions');

echo "== 3D view ==\n";
$view3d = $user->request('GET', '/plans/3d?id=' . $planId);
check($view3d['status'] === 200 && str_contains($view3d['body'], 'three'), '3D page loads local Three.js');

echo "== material and price ==\n";
$csrf = $user->csrf('/materials');
$user->request('POST', '/materials/store', [
    '_csrf_token' => $csrf, 'action' => 'material_create', 'name' => 'بلوك خرساني',
    'unit' => 'حبة', 'category_id' => '0', 'description' => '',
]);
$materialsPage = $user->request('GET', '/materials');
check(str_contains($materialsPage['body'], 'بلوك خرساني'), 'material created');
preg_match('/<option value="(\d+)"[^>]*>بلوك خرساني/', $materialsPage['body'], $m);
$materialId = (int) ($m[1] ?? 0);
if ($materialId === 0 && preg_match('/name="material_id"[^>]*>.*?<option value="(\d+)"/s', $materialsPage['body'], $m) === 1) {
    $materialId = (int) $m[1];
}
check($materialId > 0, 'material id found for pricing');
$csrf = $user->csrf('/materials');
$user->request('POST', '/materials/store', [
    '_csrf_token' => $csrf, 'action' => 'price_create', 'material_id' => $materialId,
    'supplier_id' => '0', 'price' => '500', 'currency' => 'YER', 'price_date' => '2026-12-01', 'notes' => '',
]);
$materialsPage = $user->request('GET', '/materials');
check(str_contains($materialsPage['body'], '500'), 'material price recorded');

echo "== calculations and BOQ ==\n";
$calcPage = $user->request('GET', '/calculations?project_id=' . $projectId . '&plan_id=' . $planId);
check($calcPage['status'] === 200, 'calculations page opens');
$csrf = $user->csrf('/calculations?project_id=' . $projectId . '&plan_id=' . $planId);
$r = $user->request('POST', '/calculations/run', [
    '_csrf_token' => $csrf, 'project_id' => $projectId, 'plan_id' => $planId,
    'block' => ['length' => '0.4', 'height' => '0.2', 'joint' => '0.01', 'waste_percent' => '5',
                'material_id' => (string) $materialId, 'stage_id' => '0'],
    'generate_boq' => '1',
]);
check($r['status'] === 302, 'calculation run with BOQ generation accepted');
$calcPage = $user->request('GET', '/calculations?project_id=' . $projectId . '&plan_id=' . $planId);
check(str_contains($calcPage['body'], 'BOQ') && preg_match('/\d{2,3},\d{3}/', $calcPage['body']) === 1, 'BOQ totals visible after generation');

echo "== budget, expense, purchase, stage ==\n";
$financePage = $user->request('GET', '/finance?project_id=' . $projectId);
preg_match('/name="stage_id"[^>]*><option value="">[^<]*<\/option>\s*<option value="(\d+)"/', $financePage['body'], $m);
$stageId = (int) ($m[1] ?? 0);
$csrf = $user->csrf('/finance?project_id=' . $projectId);
$user->request('POST', '/finance/store', [
    '_csrf_token' => $csrf, 'action' => 'budget_create', 'project_id' => $projectId,
    'name' => 'ميزانية البناء', 'amount' => '1000000', 'currency' => 'YER',
    'budget_date' => '2026-12-01', 'notes' => '',
]);
$csrf = $user->csrf('/finance?project_id=' . $projectId);
$user->request('POST', '/finance/store', [
    '_csrf_token' => $csrf, 'action' => 'expense_create', 'project_id' => $projectId,
    'title' => 'أجور حفر', 'category' => 'عمالة', 'amount' => '50000', 'currency' => 'YER',
    'expense_date' => '2026-12-15', 'stage_id' => (string) $stageId, 'budget_id' => '0', 'notes' => '',
]);
$csrf = $user->csrf('/finance?project_id=' . $projectId);
$user->request('POST', '/finance/store', [
    '_csrf_token' => $csrf, 'action' => 'purchase_create', 'project_id' => $projectId,
    'title' => 'شراء بلوك', 'material_id' => (string) $materialId, 'supplier_id' => '0',
    'stage_id' => (string) $stageId, 'budget_id' => '0', 'quantity' => '1000', 'unit_price' => '500',
    'currency' => 'YER', 'purchase_date' => '2026-12-16', 'notes' => '',
]);
$financePage = $user->request('GET', '/finance?project_id=' . $projectId);
check(str_contains($financePage['body'], '1,000,000'), 'budget total 1,000,000 shown');
check(str_contains($financePage['body'], '550,000'), 'actual total 550,000 (expense + purchase) shown');
check(str_contains($financePage['body'], '450,000'), 'remaining 450,000 shown');

if ($stageId > 0) {
    preg_match_all('/name="id" value="(\d+)"/', $financePage['body'], $all);
    $csrf = $user->csrf('/finance?project_id=' . $projectId);
    $user->request('POST', '/finance/store', [
        '_csrf_token' => $csrf, 'action' => 'stage_update', 'project_id' => $projectId,
        'id' => (string) $stageId, 'name' => 'تجهيز الموقع', 'status' => 'in_progress',
        'progress_percent' => '60', 'budget_amount' => '100000', 'currency' => 'YER',
        'budget_date' => '2026-12-01', 'sort_order' => '1', 'start_date' => '2026-12-01', 'end_date' => '',
    ]);
    $financePage = $user->request('GET', '/finance?project_id=' . $projectId);
    check(str_contains($financePage['body'], '60'), 'stage progress updated to 60%');
} else {
    check(false, 'stage id found for progress update');
}

echo "== analytics ==\n";
$analytics = $user->request('GET', '/analytics?project_id=' . $projectId);
check($analytics['status'] === 200 && str_contains($analytics['body'], 'chart.umd.min.js'), 'analytics page loads local Chart.js');
check(str_contains($analytics['body'], '550000') || str_contains($analytics['body'], '500000'), 'analytics JSON carries real totals');
check(!str_contains($analytics['body'], 'https://cdn'), 'no CDN in analytics page');

echo "== reports PDF and Excel ==\n";
$reports = $user->request('GET', '/reports?project_id=' . $projectId);
check($reports['status'] === 200 && str_contains($reports['body'], 'تقرير PDF'), 'reports page opens');
$pdf = $user->request('GET', '/reports/pdf?project_id=' . $projectId);
check($pdf['status'] === 200 && str_starts_with($pdf['body'], '%PDF') && strlen($pdf['body']) > 15000, 'PDF report downloads (' . strlen($pdf['body']) . ' bytes)');
foreach (['summary', 'boq', 'materials', 'expenses', 'budget'] as $type) {
    $xlsx = $user->request('GET', '/reports/excel?project_id=' . $projectId . '&type=' . $type);
    check($xlsx['status'] === 200 && str_starts_with($xlsx['body'], 'PK') && strlen($xlsx['body']) > 3000, "Excel {$type} downloads (" . strlen($xlsx['body']) . ' bytes)');
}

echo "== documents ==\n";
$pngPath = (string) tempnam(sys_get_temp_dir(), 'bunyan-doc-') . '.png';
file_put_contents($pngPath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAwMCAO+ip1sAAAAASUVORK5CYII='));
$csrf = $user->csrf('/documents?project_id=' . $projectId);
$r = $user->request('POST', '/documents/store', [
    '_csrf_token' => $csrf, 'project_id' => $projectId, 'category' => 'invoice',
    'title' => 'فاتورة البلوك', 'notes' => 'قبول نهائي',
    'document' => new CURLFile($pngPath, 'image/png', 'invoice.png'),
]);
check($r['status'] === 302, 'document upload accepted');
$docs = $user->request('GET', '/documents?project_id=' . $projectId);
check(str_contains($docs['body'], 'فاتورة البلوك'), 'document listed');
preg_match('/\/documents\/download\?id=(\d+)/', $docs['body'], $m);
$docId = (int) ($m[1] ?? 0);
check($docId > 0, 'document download link present');
$download = $user->request('GET', '/documents/download?id=' . $docId);
check($download['status'] === 200 && str_starts_with($download['body'], "\x89PNG"), 'document downloads with original content');
@unlink($pngPath);

$evilPath = (string) tempnam(sys_get_temp_dir(), 'bunyan-evil-') . '.png';
file_put_contents($evilPath, '<?php system($_GET["c"]);');
$csrf = $user->csrf('/documents?project_id=' . $projectId);
$user->request('POST', '/documents/store', [
    '_csrf_token' => $csrf, 'project_id' => $projectId, 'category' => 'image', 'title' => 'مزيف', 'notes' => '',
    'document' => new CURLFile($evilPath, 'image/png', 'evil.png'),
]);
$docs = $user->request('GET', '/documents?project_id=' . $projectId);
check(!str_contains($docs['body'], 'مزيف'), 'fake image upload rejected by content check');
@unlink($evilPath);


echo "== journey: needs, suggestions, adopt, customize, tour ==\n";
$journey = $user->request('GET', '/journey?project_id=' . $projectId);
check($journey['status'] === 200 && str_contains($journey['body'], 'رحلة بناء المنزل'), 'journey map opens');
check(str_contains($journey['body'], 'احتياجات منزلك'), 'needs form present');
$csrf = $user->csrf('/journey?project_id=' . $projectId);
$r = $user->request('POST', '/journey/needs', [
    '_csrf_token' => $csrf, 'project_id' => $projectId, 'bedrooms' => '3', 'majlis' => '1',
    'living_rooms' => '1', 'kitchens' => '1', 'bathrooms' => '2', 'parking' => '1',
    'preferences' => 'مجلس منفصل',
]);
check($r['status'] === 302 && str_contains($r['location'], '/journey/suggestions'), 'needs saved, redirected to suggestions');
$suggestions = $user->request('GET', '/journey/suggestions?project_id=' . $projectId);
check($suggestions['status'] === 200 && substr_count($suggestions['body'], 'اختيار هذا المخطط') >= 3, 'three plan options offered');
check(str_contains($suggestions['body'], '<svg'), 'suggestion previews rendered as local SVG');
preg_match('/name="option_key" value="([^"]+)"/', $suggestions['body'], $m);
$optionKey = (string) ($m[1] ?? '');
check($optionKey !== '', 'option key present');
$csrf = $user->csrf('/journey/suggestions?project_id=' . $projectId);
$r = $user->request('POST', '/journey/adopt', [
    '_csrf_token' => $csrf, 'project_id' => $projectId, 'option_key' => $optionKey,
]);
$adoptedPlanId = idFromLocation($r['location']);
check($adoptedPlanId > 0 && str_contains($r['location'], '/plans/editor'), 'adopted suggestion saved as editable plan');
$adopted = $user->request('GET', '/plans/data?id=' . $adoptedPlanId);
$adoptedData = json_decode($adopted['body'], true);
check(count($adoptedData['plan']['floors'][0]['rooms'] ?? []) >= 5, 'adopted plan has generated rooms');
check(count($adoptedData['plan']['floors'][0]['furniture'] ?? []) >= 3, 'adopted plan carries furniture elements');
$editor = $user->request('GET', '/plans/editor?id=' . $adoptedPlanId);
check(str_contains($editor['body'], 'مكتبة العناصر') || str_contains($editor['body'], 'كنبة'), 'editor element library present');

$customize = $user->request('GET', '/journey/customize?project_id=' . $projectId);
check($customize['status'] === 200 && str_contains($customize['body'], 'لوحات متناسقة'), 'customize page with palettes opens');
$csrf = $user->csrf('/journey/customize?project_id=' . $projectId);
$r = $user->request('POST', '/journey/customize', [
    '_csrf_token' => $csrf, 'project_id' => $projectId, 'palette_key' => 'warm_sand',
    'interior_wall_color' => '#F6EFE3', 'exterior_wall_color' => '#E3D3B8',
    'floor_material' => 'wood_dark', 'finish_style' => 'classic', 'furniture_style' => 'classic',
    'door_style' => 'wood', 'window_style' => 'dark_frame',
]);
check($r['status'] === 302, 'customization saved');
$view3d = $user->request('GET', '/plans/3d?id=' . $adoptedPlanId);
check(str_contains($view3d['body'], 'F6EFE3') || str_contains($view3d['body'], 'f6efe3'), 'customization reflected in 3D page');
check(str_contains($view3d['body'], 'شاهد منزلك الآن'), 'watch-my-home button present in 3D');
$tour = $user->request('GET', '/plans/tour?id=' . $adoptedPlanId);
check($tour['status'] === 200 && str_contains($tour['body'], 'gsap'), 'cinematic tour page loads local GSAP');
check(!str_contains($tour['body'], 'https://cdn'), 'no CDN in tour page');

$journey = $user->request('GET', '/journey?project_id=' . $projectId);
check(str_contains($journey['body'], 'مكتملة'), 'journey shows completed stages from real data');
check(str_contains($journey['body'], 'مساعد بُنيان') || str_contains($journey['body'], 'الخطوة التالية'), 'assistant or next step shown');

echo "== budget template on a fresh project ==\n";
$csrf = $user->csrf('/projects/create');
$r = $user->request('POST', '/projects/store', [
    '_csrf_token' => $csrf, 'name' => 'مشروع قالب الميزانية', 'description' => '',
    'location' => 'صنعاء', 'land_length' => '15', 'land_width' => '12', 'land_area' => '180',
    'floors_count' => '1', 'building_area' => '120', 'start_date' => '', 'expected_end_date' => '',
    'status' => 'draft', 'budget_amount' => '60000000', 'base_currency' => 'YER',
]);
$templateProjectId = idFromLocation($r['location']);
check($templateProjectId > 0, 'second project created for budget template');
$financePage = $user->request('GET', '/finance?project_id=' . $templateProjectId);
check(str_contains($financePage['body'], 'قالب'), 'budget template UI present');
$csrf = $user->csrf('/finance?project_id=' . $templateProjectId);
$user->request('POST', '/finance/store', [
    '_csrf_token' => $csrf, 'action' => 'budget_template_apply', 'project_id' => $templateProjectId,
    'template_key' => 'standard', 'total_amount' => '60,000,000', 'currency' => 'YER',
]);
$financePage = $user->request('GET', '/finance?project_id=' . $templateProjectId);
check(str_contains($financePage['body'], '60,000,000'), 'budget template distributed 60,000,000 (comma input accepted)');

echo "== activity log (admin) ==\n";
$activity = $admin->request('GET', '/activity');
check($activity['status'] === 200 && str_contains($activity['body'], 'إنشاء مشروع'), 'admin activity log shows project creation');
check(str_contains($activity['body'], 'إنشاء تقرير PDF'), 'activity log shows report generation');
check(str_contains($activity['body'], 'رفع مستند'), 'activity log shows document upload');

echo "== authorization and CSRF ==\n";
$csrf = $stranger->csrf('/register');
$stranger->request('POST', '/register', [
    '_csrf_token' => $csrf, 'name' => 'غريب', 'email' => 'stranger@bunyan.test',
    'password' => 'stranger-password-1', 'password_confirmation' => 'stranger-password-1',
]);
$r = $stranger->request('GET', '/reports/pdf?project_id=' . $projectId);
check($r['status'] === 403, 'stranger cannot download another user report');
$r = $stranger->request('GET', '/documents/download?id=' . $docId);
check($r['status'] === 403, 'stranger cannot download another user document');
$r = $stranger->request('GET', '/activity');
check($r['status'] === 403, 'non-admin cannot view full activity log');
$r = $user->request('POST', '/projects/store', ['name' => 'بدون CSRF']);
check($r['status'] === 302 && str_contains($r['location'], '/projects/create'), 'POST without CSRF token is rejected');

echo "\n{$checks} checks, " . count($failures) . " failures\n";
if ($failures !== []) {
    echo "FAILED: " . implode(' | ', $failures) . "\n";
    exit(1);
}
echo "ACCEPTANCE PASSED\n";
