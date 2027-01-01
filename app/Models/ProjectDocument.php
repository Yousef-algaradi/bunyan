<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/** Uploaded project documents (phase 5). Files live outside public/. */
final class ProjectDocument
{
    public const CATEGORIES = [
        'image' => 'صورة',
        'plan' => 'مخطط',
        'invoice' => 'فاتورة',
        'document' => 'مستند',
        'spreadsheet' => 'ملف Excel',
        'other' => 'أخرى',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<int,array<string,mixed>> */
    public function listForProject(int $projectId, string $category = ''): array
    {
        $sql = 'SELECT d.*, u.name AS uploader_name FROM project_documents d
                LEFT JOIN users u ON u.id = d.uploaded_by
                WHERE d.project_id = :project_id';
        $params = ['project_id' => $projectId];
        if (isset(self::CATEGORIES[$category])) {
            $sql .= ' AND d.category = :category';
            $params['category'] = $category;
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY d.created_at DESC, d.id DESC');
        $stmt->execute($params);
        return $stmt->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM project_documents WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function countForProject(int $projectId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM project_documents WHERE project_id = :id');
        $stmt->execute(['id' => $projectId]);
        return (int) $stmt->fetchColumn();
    }

    /** @param array<string,mixed> $d */
    public function create(array $d): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO project_documents
                (project_id, uploaded_by, category, title, original_name, stored_name, extension, mime_type, size_bytes, sha256, notes)
             VALUES (:project_id, :uploaded_by, :category, :title, :original_name, :stored_name, :extension, :mime_type, :size_bytes, :sha256, :notes)'
        );
        $stmt->execute($d);
        return (int) $this->pdo->lastInsertId();
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM project_documents WHERE id = :id')->execute(['id' => $id]);
    }
}
