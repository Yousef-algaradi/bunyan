<?php
declare(strict_types=1);

use App\Controllers\ActivityController;
use App\Controllers\AdminUsersController;
use App\Controllers\AnalyticsController;
use App\Controllers\AuthController;
use App\Controllers\BuilderController;
use App\Controllers\CalculationsController;
use App\Controllers\DashboardController;
use App\Controllers\DocumentsController;
use App\Controllers\JourneyController;
use App\Controllers\FinanceController;
use App\Controllers\MaterialsController;
use App\Controllers\PlansController;
use App\Controllers\ProjectsController;
use App\Controllers\ProfileController;
use App\Controllers\ReportsController;
use App\Controllers\SetupController;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;
use Dotenv\Dotenv;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;

if (PHP_SAPI === 'cli-server') {
    $requestedFile = __DIR__ . parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    if (is_file($requestedFile) && realpath($requestedFile) !== __FILE__) {
        return false;
    }
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

if (is_file($root . '/.env')) {
    Dotenv::createImmutable($root)->safeLoad();
}

$config = require $root . '/config/app.php';

// Never leak paths or stack traces to visitors, whatever the host default is.
ini_set('display_errors', !empty($config['debug']) ? '1' : '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
$basePath = Router::basePath();
$path = Router::path($basePath);
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
// Inline scripts/styles exist in a few views (plan JSON, chart data), so
// 'unsafe-inline' is required for now; everything else is same-origin only.
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; "
    . "style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; "
    . "connect-src 'self'; worker-src 'self' blob:; object-src 'none'; base-uri 'self'; "
    . "form-action 'self'; frame-ancestors 'self'");
$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
if ($isHttps) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

Session::start($config);
Session::enforceIdleTimeout((int) ($config['session_idle_timeout'] ?? 14400), $config);

$logger = new Logger('bunyan');
$logger->pushHandler(new StreamHandler($root . '/storage/logs/app.log', Logger::WARNING));

try {
    $router = new Router();
    // Controllers are created lazily inside each route closure. Several of
    // them connect to the database in their constructor, so instantiating
    // them all up front would break /setup on a fresh install where the
    // MySQL database does not exist yet (error 1049).

    $router->get('/', static fn () => View::redirect($basePath, '/builder'));
    $router->get('/setup', fn () => (new SetupController($config, $basePath))->index());
    $router->post('/setup', fn () => (new SetupController($config, $basePath))->store());
    $router->get('/login', fn () => (new AuthController($config, $basePath))->login());
    $router->post('/login', fn () => (new AuthController($config, $basePath))->authenticate());
    $router->get('/register', fn () => (new AuthController($config, $basePath))->register());
    $router->post('/register', fn () => (new AuthController($config, $basePath))->storeRegister());
    $router->post('/logout', fn () => (new AuthController($config, $basePath))->logout());
    $router->get('/profile', fn () => (new ProfileController($config, $basePath))->index());
    $router->post('/profile', fn () => (new ProfileController($config, $basePath))->update());
    $router->post('/profile/password', fn () => (new ProfileController($config, $basePath))->changePassword());
    $router->get('/admin/users', fn () => (new AdminUsersController($config, $basePath))->index());
    $router->post('/admin/users/reset-password', fn () => (new AdminUsersController($config, $basePath))->resetPassword());
    $router->post('/admin/users/role', fn () => (new AdminUsersController($config, $basePath))->changeRole());
    $router->post('/admin/users/toggle-active', fn () => (new AdminUsersController($config, $basePath))->toggleActive());
    $router->get('/builder', fn () => (new BuilderController($config, $basePath))->index());
    $router->post('/builder/create', fn () => (new BuilderController($config, $basePath))->create());
    $router->get('/builder/show', fn () => (new BuilderController($config, $basePath))->show());
    $router->post('/builder/save', fn () => (new BuilderController($config, $basePath))->save());
    $router->post('/builder/price', fn () => (new BuilderController($config, $basePath))->price());
    $router->post('/builder/customize', fn () => (new BuilderController($config, $basePath))->customize());
    $router->post('/builder/finish', fn () => (new BuilderController($config, $basePath))->finish());
    $router->post('/builder/prices/update', fn () => (new BuilderController($config, $basePath))->updatePrices());
    $router->get('/builder/plan', fn () => (new BuilderController($config, $basePath))->planPrint());
    $router->get('/builder/plan-pdf', fn () => (new BuilderController($config, $basePath))->planPdf());
    $router->get('/dashboard', fn () => (new DashboardController($config, $basePath))->index());
    $router->get('/projects', fn () => (new ProjectsController($config, $basePath))->index());
    $router->get('/projects/create', fn () => (new ProjectsController($config, $basePath))->create());
    $router->post('/projects/store', fn () => (new ProjectsController($config, $basePath))->store());
    $router->get('/projects/show', fn () => (new ProjectsController($config, $basePath))->show());
    $router->get('/projects/edit', fn () => (new ProjectsController($config, $basePath))->edit());
    $router->post('/projects/update', fn () => (new ProjectsController($config, $basePath))->update());
    $router->post('/projects/archive', fn () => (new ProjectsController($config, $basePath))->archive());
    $router->post('/projects/delete', fn () => (new ProjectsController($config, $basePath))->delete());
    $router->post('/projects/structure', fn () => (new ProjectsController($config, $basePath))->structure());
    $router->get('/materials', fn () => (new MaterialsController($config, $basePath))->index());
    $router->post('/materials/store', fn () => (new MaterialsController($config, $basePath))->store());
    $router->get('/finance', fn () => (new FinanceController($config, $basePath))->index());
    $router->post('/finance/store', fn () => (new FinanceController($config, $basePath))->store());
    $router->get('/plans', fn () => (new PlansController($config, $basePath))->index());
    $router->post('/plans/store', fn () => (new PlansController($config, $basePath))->store());
    $router->get('/plans/editor', fn () => (new PlansController($config, $basePath))->editor());
    $router->post('/plans/save', fn () => (new PlansController($config, $basePath))->save());
    $router->get('/plans/3d', fn () => (new PlansController($config, $basePath))->view3d());
    $router->get('/plans/data', fn () => (new PlansController($config, $basePath))->data());
    $router->get('/calculations', fn () => (new CalculationsController($config, $basePath))->index());
    $router->post('/calculations/run', fn () => (new CalculationsController($config, $basePath))->run());
    $router->post('/calculations/boq', fn () => (new CalculationsController($config, $basePath))->boqStore());
    $router->get('/plans/versions', fn () => (new PlansController($config, $basePath))->versions());
    $router->post('/plans/restore', fn () => (new PlansController($config, $basePath))->restore());
    $router->get('/reports', fn () => (new ReportsController($config, $basePath))->index());
    $router->get('/reports/pdf', fn () => (new ReportsController($config, $basePath))->pdf());
    $router->get('/reports/excel', fn () => (new ReportsController($config, $basePath))->excel());
    $router->get('/analytics', fn () => (new AnalyticsController($config, $basePath))->index());
    $router->get('/documents', fn () => (new DocumentsController($config, $basePath))->index());
    $router->post('/documents/store', fn () => (new DocumentsController($config, $basePath))->store());
    $router->get('/documents/download', fn () => (new DocumentsController($config, $basePath))->download());
    $router->post('/documents/delete', fn () => (new DocumentsController($config, $basePath))->delete());
    $router->get('/activity', fn () => (new ActivityController($config, $basePath))->index());
    $router->get('/journey', fn () => (new JourneyController($config, $basePath))->index());
    $router->post('/journey/needs', fn () => (new JourneyController($config, $basePath))->saveNeeds());
    $router->get('/journey/suggestions', fn () => (new JourneyController($config, $basePath))->suggestions());
    $router->post('/journey/adopt', fn () => (new JourneyController($config, $basePath))->adopt());
    $router->get('/journey/customize', fn () => (new JourneyController($config, $basePath))->customize());
    $router->post('/journey/customize', fn () => (new JourneyController($config, $basePath))->saveCustomization());
    $router->post('/journey/assistant', fn () => (new JourneyController($config, $basePath))->assistantAction());
    $router->get('/plans/tour', fn () => (new PlansController($config, $basePath))->tour());
    $router->get('/health', static function () use ($config, $root): void {
        $assets = [
            'public/assets/vendor/bootstrap/bootstrap.rtl.min.css',
            'public/assets/vendor/bootstrap-icons/bootstrap-icons.css',
            'public/assets/vendor/fonts/ibm-plex-sans-arabic-arabic-400-normal.woff2',
            'public/assets/vendor/konva/konva.min.js',
            'public/assets/vendor/three/three.module.js',
            'public/assets/vendor/three/three.core.js',
            'public/assets/vendor/three/OrbitControls.js',
            'public/assets/vendor/chart/chart.umd.min.js',
            'public/assets/vendor/gsap/gsap.min.js',
            'public/assets/js/builder.js',
            'public/assets/css/builder.css',
        ];
        $ready = count(array_filter($assets, static fn (string $asset): bool => is_file($root . '/' . $asset)));
        header('Content-Type: application/json; charset=utf-8');
        $payload = [
            'status' => $ready === count($assets) ? 'ok' : 'degraded',
            'app' => 'BUNYAN',
            'local_assets_ready' => $ready,
            'local_assets_total' => count($assets),
        ];
        // Version fingerprinting helps attackers; only expose it locally.
        if (($config['env'] ?? 'local') !== 'production') {
            $payload['php'] = PHP_VERSION;
            $payload['database_driver'] = (string) $config['database']['connection'];
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    });

    if (!$router->dispatch($method, $path)) {
        http_response_code(404);
        View::render('errors/404', [
            'basePath' => $basePath,
            'title' => 'الصفحة غير موجودة | بُنيان',
        ], 'layouts/auth');
    }
} catch (Throwable $e) {
    $logger->error($e->getMessage(), [
        'exception' => $e::class,
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'path' => $path,
        'method' => $method,
    ]);
    if (!headers_sent()) {
        http_response_code(500);
    }
    View::render('errors/500', [
        'basePath' => $basePath,
        'title' => 'خطأ | بُنيان',
        'debugMessage' => !empty($config['debug']) ? $e->getMessage() : null,
    ], 'layouts/auth');
}
