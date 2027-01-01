<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Project;
use App\Models\ProjectDocument;
use App\Services\DocumentService;

final class DocumentsController extends Controller
{
    private Project $projects;
    private ProjectDocument $documents;
    private DocumentService $service;

    /** @param array<string,mixed> $config */
    public function __construct(array $config, string $basePath)
    {
        parent::__construct($config, $basePath);
        $this->projects = new Project($this->pdo);
        $this->documents = new ProjectDocument($this->pdo);
        $this->service = new DocumentService($this->documents, DocumentService::storageDir());
    }

    public function index(): void
    {
        $user = $this->user('documents.view');
        $accessible = $this->projects->listAccessible($user);
        $projectId = (int) ($_GET['project_id'] ?? ($accessible[0]['id'] ?? 0));
        $project = null;
        foreach ($accessible as $candidate) {
            if ((int) $candidate['id'] === $projectId) {
                $project = $candidate;
                break;
            }
        }
        $category = (string) ($_GET['category'] ?? '');
        $this->render('documents/index', 'المستندات | بُنيان', '/documents', $user, [
            'accessibleProjects' => $accessible,
            'project' => $project,
            'documents' => $project !== null ? $this->documents->listForProject((int) $project['id'], $category) : [],
            'category' => $category,
            'categories' => ProjectDocument::CATEGORIES,
            'canManage' => in_array('documents.manage', $user['permissions'] ?? [], true),
            'maxMb' => (int) (DocumentService::MAX_BYTES / (1024 * 1024)),
        ]);
    }

    public function store(): void
    {
        $user = $this->user('documents.manage');
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $back = '/documents' . ($projectId > 0 ? '?project_id=' . $projectId : '');
        $this->guardCsrf($back);
        $project = $this->accessibleProject($user, $projectId);
        try {
            $file = $_FILES['document'] ?? ['error' => UPLOAD_ERR_NO_FILE];
            $id = $this->service->store(
                (int) $project['id'],
                (int) $user['id'],
                (string) ($_POST['category'] ?? 'document'),
                (string) ($_POST['title'] ?? ''),
                isset($_POST['notes']) ? (string) $_POST['notes'] : null,
                is_array($file) ? $file : ['error' => UPLOAD_ERR_NO_FILE]
            );
            $this->activity->record((int) $user['id'], 'document.uploaded', 'project_document', $id, [
                'project_id' => (int) $project['id'],
                'title' => (string) ($_POST['title'] ?? ''),
            ]);
            $this->ok($back, 'تم رفع المستند وحفظه بأمان خارج مجلد الويب العام.');
        } catch (\Throwable $e) {
            $this->fail($back, $e, 'تعذر رفع المستند الآن.');
        }
    }

    public function download(): void
    {
        $user = $this->user('documents.view');
        $document = $this->documents->find((int) ($_GET['id'] ?? 0));
        if ($document === null) {
            $this->notFound($user);
        }
        $this->accessibleProject($user, (int) $document['project_id']);
        $path = $this->service->pathFor($document);
        if ($path === null) {
            $this->notFound($user);
        }
        $this->activity->record((int) $user['id'], 'document.downloaded', 'project_document', (int) $document['id'], [
            'project_id' => (int) $document['project_id'],
        ]);
        $filename = str_replace(['"', "\r", "\n"], '', (string) $document['original_name']);
        header('Content-Type: ' . (string) $document['mime_type']);
        header('Content-Disposition: attachment; filename*=UTF-8\'\'' . rawurlencode($filename));
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }

    public function delete(): void
    {
        $user = $this->user('documents.manage');
        $documentId = (int) ($_POST['id'] ?? 0);
        $document = $this->documents->find($documentId);
        $back = '/documents' . ($document !== null ? '?project_id=' . (int) $document['project_id'] : '');
        $this->guardCsrf($back);
        if ($document === null) {
            $this->notFound($user);
        }
        $this->accessibleProject($user, (int) $document['project_id']);
        $this->service->delete($document);
        $this->activity->record((int) $user['id'], 'document.deleted', 'project_document', $documentId, [
            'project_id' => (int) $document['project_id'],
            'title' => (string) $document['title'],
        ]);
        $this->ok($back, 'تم حذف المستند وملفه.');
    }

    /** @param array<string,mixed> $user @return array<string,mixed> */
    private function accessibleProject(array $user, int $projectId): array
    {
        $project = $projectId > 0 ? $this->projects->find($projectId) : null;
        if ($project === null) {
            $this->notFound($user);
        }
        if (!Project::canAccess($user, $project)) {
            $this->forbidden($user);
        }
        return $project;
    }
}
