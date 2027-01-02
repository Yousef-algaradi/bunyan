<?php
declare(strict_types=1);

/**
 * BUNYAN «ابنِ بيتك» builder acceptance over HTTP.
 * Usage: php tests/acceptance/builder-acceptance.php http://127.0.0.1:8096
 * Target must be a FRESH install (empty database) served locally.
 * Scenario: setup admin -> builder home -> create house (land/floors/family)
 * -> builder screen with price -> save plan -> price endpoint -> palette
 * -> finish level -> print plan -> PDF -> stranger forbidden -> CSRF.
 */

$base = rtrim((string) ($argv[1] ?? 'http://127.0.0.1:8096'), '/');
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

final class BuilderClient
{
    private string $jar;

    public function __construct(private string $base)
    {
        $this->jar = (string) tempnam(sys_get_temp_dir(), 'bunyan-builder-');
    }

    /** @param array<string,mixed>|null $data @return array{status:int,body:string,location:string} */
    public function request(string $method, string $path, ?array $data = null): array
    {
        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_COOKIEFILE => $this->jar, CURLOPT_TIMEOUT => 60,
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
        $location = preg_match('/^Location:\s*(.+)$/mi', $headers, $m) === 1 ? trim($m[1]) : '';
        return ['status' => $status, 'body' => substr($raw, $headerSize), 'location' => $location];
    }

    public function csrf(string $path): string
    {
        $page = $this->request('GET', $path);
        if (preg_match('/name="_csrf_token" value="([a-f0-9]+)"/', $page['body'], $m) === 1) {
            return $m[1];
        }
        if (preg_match('/"csrf"\s*:\s*"([a-f0-9]+)"/', $page['body'], $m) === 1) {
            return $m[1];
        }
        return '';
    }
}

$admin = new BuilderClient($base);
$stranger = new BuilderClient($base);

echo "== setup ==\n";
$csrf = $admin->csrf('/setup');
$admin->request('POST', '/setup', ['_csrf_token' => $csrf, 'action' => 'migrate']);
$csrf = $admin->csrf('/setup');
$r = $admin->request('POST', '/setup', [
    '_csrf_token' => $csrf, 'action' => 'create_admin', 'name' => 'يوسف المدير',
    'email' => 'admin@bunyan.test', 'password' => 'admin-password-123',
    'password_confirmation' => 'admin-password-123',
]);
check($r['status'] === 302 && str_contains($r['location'], '/builder'), 'admin lands in the builder');

echo "== builder home & create house ==\n";
$home = $admin->request('GET', '/builder');
check($home['status'] === 200 && str_contains($home['body'], 'ابنِ بيتك'), 'builder home shows');
check(!str_contains($home['body'], 'ميزانية') && !str_contains($home['body'], 'مصروفات'), 'no budgets/expenses in builder home');
$csrf = $admin->csrf('/builder');
$r = $admin->request('POST', '/builder/create', [
    '_csrf_token' => $csrf, 'name' => 'بيت القبول', 'land_length' => '15', 'land_width' => '12',
    'floors_count' => '2', 'family' => 'small', 'finish_level' => 'medium', 'setback' => '1.5',
]);
$projectId = preg_match('/project_id=(\d+)/', $r['location'], $m) === 1 ? (int) $m[1] : 0;
check($r['status'] === 302 && $projectId > 0, 'house created and redirects to builder');

echo "== builder screen, price, save ==\n";
$show = $admin->request('GET', '/builder/show?project_id=' . $projectId);
check($show['status'] === 200 && str_contains($show['body'], 'BUNYAN_BUILDER'), 'builder screen loads with data');
check(str_contains($show['body'], 'السعر النهائي'), 'final price pill present');
$data = null;
if (preg_match('/window\.BUNYAN_BUILDER\s*=\s*(\{.*?\});/s', $show['body'], $m) === 1) {
    $data = json_decode($m[1], true);
}
check(is_array($data) && ($data['price']['total'] ?? 0) > 0, 'server final price is positive');
check(is_array($data) && count($data['plan']['floors'] ?? []) === 2, 'two floors generated');
$footL = (float) ($data['project']['building_length'] ?? 0);
$footW = (float) ($data['project']['building_width'] ?? 0);
$within = true;
foreach ((array) ($data['plan']['floors'] ?? []) as $floor) {
    foreach ((array) ($floor['rooms'] ?? []) as $room) {
        if ((float) $room['x'] + (float) $room['width'] > $footL + 0.01
            || (float) $room['y'] + (float) $room['depth'] > $footW + 0.01) {
            $within = false;
        }
    }
}
check($within && $footL <= 12.01 && $footW <= 9.01, 'plan fits the footprint inside the land');
$csrf = (string) ($data['csrf'] ?? '');
$planJson = (string) json_encode($data['plan'] ?? [], JSON_UNESCAPED_UNICODE);
$r = $admin->request('POST', '/builder/save', [
    '_csrf_token' => $csrf, 'project_id' => $projectId,
    'plan_id' => (int) ($data['planId'] ?? 0), 'plan_json' => $planJson,
]);
$save = json_decode($r['body'], true);
check(($save['ok'] ?? false) === true && ($save['price']['total'] ?? 0) > 0, 'plan saves with confirmed price');
$r = $admin->request('POST', '/builder/price', [
    '_csrf_token' => $csrf, 'project_id' => $projectId, 'plan_json' => $planJson, 'finish_level' => 'luxury',
]);
$lux = json_decode($r['body'], true);
check(($lux['ok'] ?? false) === true && ($lux['price']['total'] ?? 0) > ($save['price']['total'] ?? 0),
    'luxury finish costs more than medium');
$r = $admin->request('POST', '/builder/customize', [
    '_csrf_token' => $csrf, 'project_id' => $projectId, 'palette_key' => 'warm_sand',
]);
check((json_decode($r['body'], true)['ok'] ?? false) === true, 'palette applies and saves');
$r = $admin->request('POST', '/builder/finish', [
    '_csrf_token' => $csrf, 'project_id' => $projectId, 'finish_level' => 'economic',
]);
check((json_decode($r['body'], true)['ok'] ?? false) === true, 'finish level saves');

echo "== print & PDF ==\n";
$print = $admin->request('GET', '/builder/plan?project_id=' . $projectId);
check($print['status'] === 200 && str_contains($print['body'], 'من منتجات يوسف'), 'print plan shows brand');
check(str_contains($print['body'], 'مهندس'), 'print plan carries engineering-limits note');
$pdf = $admin->request('GET', '/builder/plan-pdf?project_id=' . $projectId);
check($pdf['status'] === 200 && str_starts_with($pdf['body'], '%PDF'), 'plan PDF downloads');

echo "== security ==\n";
$r = $stranger->request('GET', '/builder/show?project_id=' . $projectId);
check(in_array($r['status'], [302, 403], true), 'stranger cannot open the house');
$r = $admin->request('POST', '/builder/save', ['project_id' => $projectId, 'plan_id' => 1, 'plan_json' => $planJson]);
check($r['status'] === 419, 'CSRF enforced on builder save');

echo "\n{$checks} checks, " . count($failures) . " failures\n";
exit($failures === [] ? 0 : 1);
