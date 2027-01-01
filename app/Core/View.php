<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class View
{
    /** @param array<string,mixed> $data */
    public static function render(string $view, array $data = [], string $layout = 'layouts/app'): void
    {
        $basePath = (string) ($data['basePath'] ?? '');
        $title = (string) ($data['title'] ?? 'BUNYAN | بُنيان');
        $contentView = dirname(__DIR__, 2) . '/views/' . $view . '.php';
        if (!is_file($contentView)) {
            throw new RuntimeException('View not found: ' . $view);
        }
        extract($data, EXTR_SKIP);
        require dirname(__DIR__, 2) . '/views/' . $layout . '.php';
    }

    public static function redirect(string $basePath, string $path): never
    {
        header('Location: ' . $basePath . $path);
        exit;
    }
}
