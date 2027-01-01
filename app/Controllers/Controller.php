<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Session;
use App\Core\View;
use App\Middleware\AuthMiddleware;
use App\Models\ActivityLog;
use App\Models\User;
use PDO;

abstract class Controller
{
    protected PDO $pdo;
    protected ActivityLog $activity;

    /** @param array<string,mixed> $config */
    public function __construct(protected array $config, protected string $basePath)
    {
        $this->pdo = Database::connection($config['database']);
        $this->activity = new ActivityLog($this->pdo);
    }

    /** @return array<string,mixed> */
    protected function user(string $permission): array
    {
        return (new AuthMiddleware(new User($this->pdo), $this->basePath, $this->pdo))->requirePermission($permission);
    }

    protected function guardCsrf(string $redirectPath): void
    {
        if (!Session::validateCsrf($_POST['_csrf_token'] ?? null)) {
            Session::flash('error', 'انتهت صلاحية النموذج. حاول مرة أخرى.');
            View::redirect($this->basePath, $redirectPath);
        }
    }

    /** @param array<string,mixed> $data */
    protected function render(string $view, string $title, string $currentPath, array $user, array $data = []): void
    {
        View::render($view, array_merge([
            'basePath' => $this->basePath,
            'title' => $title,
            'currentPath' => $currentPath,
            'user' => $user,
            'csrfToken' => Session::csrfToken(),
            'success' => Session::pullFlash('success'),
            'error' => Session::pullFlash('error'),
            'old' => Session::pullOldInput(),
        ], $data));
    }

    protected function redirect(string $path): never
    {
        View::redirect($this->basePath, $path);
    }

    protected function fail(string $path, \Throwable $e, string $fallback = 'تعذر تنفيذ العملية الآن.'): never
    {
        Session::flashOldInput($_POST);
        Session::flash('error', $e instanceof \InvalidArgumentException ? $e->getMessage() : $fallback);
        $this->redirect($path);
    }

    protected function ok(string $path, string $message): never
    {
        Session::flash('success', $message);
        $this->redirect($path);
    }

    protected function forbidden(array $user): never
    {
        http_response_code(403);
        $this->render('errors/403', 'غير مصرح | بُنيان', '/forbidden', $user);
        exit;
    }

    protected function notFound(array $user): never
    {
        http_response_code(404);
        View::render('errors/404', ['basePath' => $this->basePath, 'title' => 'غير موجود | بُنيان', 'user' => $user, 'csrfToken' => Session::csrfToken(), 'currentPath' => '/404']);
        exit;
    }
}
