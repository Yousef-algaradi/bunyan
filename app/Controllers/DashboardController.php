<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Session;
use App\Core\View;
use App\Middleware\AuthMiddleware;
use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\Finance;
use App\Models\User;
use App\Services\CurrencyService;
use App\Services\DashboardService;
use App\Services\FinanceService;

final class DashboardController
{
    /** @param array<string,mixed> $config */
    public function __construct(private array $config, private string $basePath)
    {
    }

    public function index(): void
    {
        $pdo = Database::connection($this->config['database']);
        $users = new User($pdo);
        $user = (new AuthMiddleware($users, $this->basePath, $pdo))->requirePermission('dashboard.view');
        $permissions = $user['permissions'] ?? [];
        $isAdmin = in_array('administrator', $user['roles'] ?? [], true);
        $root = dirname(__DIR__, 2);
        $assets = [
            'Bootstrap RTL' => 'public/assets/vendor/bootstrap/bootstrap.rtl.min.css',
            'Bootstrap Icons' => 'public/assets/vendor/bootstrap-icons/bootstrap-icons.css',
            'IBM Plex Sans Arabic' => 'public/assets/vendor/fonts/ibm-plex-sans-arabic-arabic-400-normal.woff2',
            'Konva.js' => 'public/assets/vendor/konva/konva.min.js',
            'Three.js' => 'public/assets/vendor/three/three.module.js',
            'Three.js Core' => 'public/assets/vendor/three/three.core.js',
            'OrbitControls' => 'public/assets/vendor/three/OrbitControls.js',
            'Chart.js' => 'public/assets/vendor/chart/chart.umd.min.js',
        ];
        $assetChecks = [];
        foreach ($assets as $label => $path) {
            $assetChecks[] = ['label' => $label, 'ready' => is_file($root . '/' . $path)];
        }

        $finance = new Finance($pdo);
        $dashboardStats = (new DashboardService($pdo, new Project($pdo), $finance, new FinanceService($pdo, $finance, new CurrencyService($pdo))))->stats($user);

        View::render('dashboard/index', [
            'basePath' => $this->basePath,
            'title' => 'لوحة التحكم | بُنيان',
            'currentPath' => '/dashboard',
            'user' => $user,
            'projectCount' => $dashboardStats['project_count'],
            'dashboardStats' => $dashboardStats,
            'userCount' => in_array('users.view', $permissions, true) ? $users->countAll() : null,
            'activeUserCount' => in_array('users.view', $permissions, true) ? $users->countActive() : null,
            'recentActivity' => (new ActivityLog($pdo))->recent(6, $isAdmin ? null : (int) $user['id']),
            'phpVersion' => PHP_VERSION,
            'databaseDriver' => (string) $this->config['database']['connection'],
            'assetChecks' => $assetChecks,
            'csrfToken' => Session::csrfToken(),
            'success' => Session::pullFlash('success'),
            'error' => Session::pullFlash('error'),
        ]);
    }
}
