<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Project;
use App\Services\AnalyticsService;

final class AnalyticsController extends Controller
{
    public function index(): void
    {
        $user = $this->user('analytics.view');
        $projects = new Project($this->pdo);
        $accessible = $projects->listAccessible($user);

        $projectId = (int) ($_GET['project_id'] ?? 0);
        $selected = null;
        $scope = $accessible;
        if ($projectId > 0) {
            foreach ($accessible as $candidate) {
                if ((int) $candidate['id'] === $projectId) {
                    $selected = $candidate;
                    $scope = [$candidate];
                    break;
                }
            }
            if ($selected === null) {
                $this->forbidden($user);
            }
        }

        $charts = (new AnalyticsService($this->pdo))->charts($scope);
        $this->render('analytics/index', 'التحليلات | بُنيان', '/analytics', $user, [
            'accessibleProjects' => $accessible,
            'project' => $selected,
            'charts' => $charts,
        ]);
    }
}
