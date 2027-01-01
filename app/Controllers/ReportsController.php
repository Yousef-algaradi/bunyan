<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Project;
use App\Services\ExcelExportService;
use App\Services\PdfReportService;
use App\Services\ReportDataService;

final class ReportsController extends Controller
{
    private Project $projects;
    private ReportDataService $reports;

    /** @param array<string,mixed> $config */
    public function __construct(array $config, string $basePath)
    {
        parent::__construct($config, $basePath);
        $this->projects = new Project($this->pdo);
        $this->reports = new ReportDataService($this->pdo);
    }

    public function index(): void
    {
        $user = $this->user('reports.view');
        $accessible = $this->projects->listAccessible($user);
        $project = $this->selectedProject($accessible);
        $this->render('reports/index', 'التقارير | بُنيان', '/reports', $user, [
            'accessibleProjects' => $accessible,
            'project' => $project,
            'report' => $project !== null ? $this->reports->projectReport($project) : null,
            'excelTypes' => ExcelExportService::TYPES,
        ]);
    }

    public function pdf(): void
    {
        $user = $this->user('reports.view');
        $project = $this->accessibleProjectOrFail($user);
        $report = $this->reports->projectReport($project);
        $binary = (new PdfReportService())->projectPdf($report);
        $this->activity->record((int) $user['id'], 'report.pdf', 'project', (int) $project['id'], [
            'project_name' => (string) $project['name'],
        ]);
        $this->download($binary, 'application/pdf', 'bunyan-project-' . (int) $project['id'] . '-report.pdf');
    }

    public function excel(): void
    {
        $user = $this->user('reports.view');
        $project = $this->accessibleProjectOrFail($user);
        $type = (string) ($_GET['type'] ?? 'summary');
        if (!isset(ExcelExportService::TYPES[$type])) {
            $type = 'summary';
        }
        $report = $this->reports->projectReport($project);
        $binary = (new ExcelExportService())->export($type, $report, $this->reports->materialsExport());
        $this->activity->record((int) $user['id'], 'report.excel', 'project', (int) $project['id'], [
            'project_name' => (string) $project['name'],
            'type' => $type,
        ]);
        $this->download(
            $binary,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'bunyan-project-' . (int) $project['id'] . '-' . $type . '.xlsx'
        );
    }

    /** @param array<int,array<string,mixed>> $accessible @return array<string,mixed>|null */
    private function selectedProject(array $accessible): ?array
    {
        $projectId = (int) ($_GET['project_id'] ?? ($accessible[0]['id'] ?? 0));
        foreach ($accessible as $candidate) {
            if ((int) $candidate['id'] === $projectId) {
                return $candidate;
            }
        }
        return null;
    }

    /** @param array<string,mixed> $user @return array<string,mixed> */
    private function accessibleProjectOrFail(array $user): array
    {
        $projectId = (int) ($_GET['project_id'] ?? 0);
        $project = $projectId > 0 ? $this->projects->find($projectId) : null;
        if ($project === null) {
            $this->notFound($user);
        }
        if (!Project::canAccess($user, $project)) {
            $this->forbidden($user);
        }
        return $project;
    }

    private function download(string $binary, string $mime, string $filename): never
    {
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($binary));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        echo $binary;
        exit;
    }
}
