<?php
declare(strict_types=1);

namespace App\Models;

use InvalidArgumentException;
use PDO;

/**
 * Journey expansion data: project needs, stage progress, design
 * customization and assistant actions (migration 008). Upserts are
 * written per-driver (MySQL / SQLite) so tests and production agree.
 */
final class Journey
{
    public const NEEDS_DEFAULTS = [
        'bedrooms' => 3, 'majlis' => 1, 'living_rooms' => 1,
        'kitchens' => 1, 'bathrooms' => 2, 'parking' => 0, 'preferences' => null,
    ];

    public const CUSTOMIZATION_DEFAULTS = [
        'palette_key' => 'bunyan',
        'interior_wall_color' => '#F3EFE6',
        'exterior_wall_color' => '#E8DFCE',
        'floor_material' => 'wood_light',
        'finish_style' => 'modern',
        'furniture_style' => 'modern',
        'door_style' => 'wood',
        'window_style' => 'dark_frame',
    ];

    public const PROGRESS_STATUSES = ['pending', 'in_progress', 'completed'];

    public function __construct(private PDO $pdo)
    {
    }

    private function isMysql(): bool
    {
        return (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }

    /**
     * Driver-aware upsert for a table whose conflict target is $conflictColumns.
     *
     * @param array<string,mixed> $row column => value (inserted and updated)
     * @param string[] $conflictColumns
     */
    private function upsert(string $table, array $row, array $conflictColumns): void
    {
        $columns = array_keys($row);
        $placeholders = array_map(static fn (string $c): string => ':' . $c, $columns);
        $updateColumns = array_values(array_diff($columns, $conflictColumns));
        $sql = 'INSERT INTO ' . $table . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $placeholders) . ')';
        if ($updateColumns !== []) {
            if ($this->isMysql()) {
                $sets = array_map(static fn (string $c): string => $c . ' = VALUES(' . $c . ')', $updateColumns);
                $sql .= ' ON DUPLICATE KEY UPDATE ' . implode(', ', $sets);
            } else {
                $sets = array_map(static fn (string $c): string => $c . ' = excluded.' . $c, $updateColumns);
                $sql .= ' ON CONFLICT(' . implode(', ', $conflictColumns) . ') DO UPDATE SET ' . implode(', ', $sets);
            }
        }
        $this->pdo->prepare($sql)->execute($row);
    }

    /** @return array<string,mixed>|null */
    public function needs(int $projectId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM project_needs WHERE project_id = :project_id LIMIT 1');
        $stmt->execute(['project_id' => $projectId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        foreach (['project_id', 'bedrooms', 'majlis', 'living_rooms', 'kitchens', 'bathrooms', 'parking'] as $field) {
            $row[$field] = (int) $row[$field];
        }
        return $row;
    }

    /** Partial input is merged over the saved row (or defaults) before upsert. @param array<string,mixed> $data */
    public function saveNeeds(int $projectId, array $data): void
    {
        $current = $this->needs($projectId) ?? self::NEEDS_DEFAULTS;
        $row = ['project_id' => $projectId];
        foreach (['bedrooms', 'majlis', 'living_rooms', 'kitchens', 'bathrooms'] as $field) {
            $value = array_key_exists($field, $data) ? (int) $data[$field] : (int) $current[$field];
            $row[$field] = max(0, min(20, $value));
        }
        $parking = array_key_exists('parking', $data) ? $data['parking'] : $current['parking'];
        $row['parking'] = filter_var($parking, FILTER_VALIDATE_BOOLEAN) || (int) $parking === 1 ? 1 : 0;
        if (array_key_exists('preferences', $data)) {
            $preferences = is_string($data['preferences']) ? trim($data['preferences']) : null;
            $row['preferences'] = $preferences === '' ? null : $preferences;
        } else {
            $row['preferences'] = $current['preferences'] ?? null;
        }
        $row['updated_at'] = date('Y-m-d H:i:s');
        $this->upsert('project_needs', $row, ['project_id']);
    }

    /** @return array<string,array<string,mixed>> stage_key => row */
    public function progress(int $projectId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM journey_progress WHERE project_id = :project_id ORDER BY stage_key');
        $stmt->execute(['project_id' => $projectId]);
        $out = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $row['project_id'] = (int) $row['project_id'];
            $out[(string) $row['stage_key']] = $row;
        }
        return $out;
    }

    public function saveProgress(int $projectId, string $stage, string $status): void
    {
        $stage = trim($stage);
        if ($stage === '' || mb_strlen($stage) > 40) {
            throw new InvalidArgumentException('مفتاح مرحلة الرحلة غير صالح.');
        }
        if (!in_array($status, self::PROGRESS_STATUSES, true)) {
            throw new InvalidArgumentException('حالة مرحلة الرحلة يجب أن تكون pending أو in_progress أو completed.');
        }
        $this->upsert('journey_progress', [
            'project_id' => $projectId,
            'stage_key' => $stage,
            'status' => $status,
            'completed_at' => $status === 'completed' ? date('Y-m-d H:i:s') : null,
            'updated_at' => date('Y-m-d H:i:s'),
        ], ['project_id', 'stage_key']);
    }

    /** @return array<string,mixed>|null */
    public function customization(int $projectId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM design_customizations WHERE project_id = :project_id LIMIT 1');
        $stmt->execute(['project_id' => $projectId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        $row['project_id'] = (int) $row['project_id'];
        return $row;
    }

    /** Partial input is merged over the saved row (or defaults) before upsert. @param array<string,mixed> $data */
    public function saveCustomization(int $projectId, array $data): void
    {
        $current = $this->customization($projectId) ?? self::CUSTOMIZATION_DEFAULTS;
        $row = ['project_id' => $projectId];
        foreach (self::CUSTOMIZATION_DEFAULTS as $field => $default) {
            $value = array_key_exists($field, $data) ? trim((string) $data[$field]) : (string) ($current[$field] ?? $default);
            $row[$field] = $value !== '' ? mb_substr($value, 0, $field === 'interior_wall_color' || $field === 'exterior_wall_color' ? 7 : 40) : $default;
        }
        $row['updated_at'] = date('Y-m-d H:i:s');
        $this->upsert('design_customizations', $row, ['project_id']);
    }

    /** Records an assistant suggestion action once; repeats are ignored (unique key). */
    public function recordAssistantAction(int $projectId, int $userId, string $key, string $action): void
    {
        $key = trim($key);
        $action = trim($action);
        if ($key === '' || mb_strlen($key) > 80) {
            throw new InvalidArgumentException('مفتاح اقتراح المساعد غير صالح.');
        }
        if ($action === '' || mb_strlen($action) > 20) {
            throw new InvalidArgumentException('إجراء اقتراح المساعد غير صالح.');
        }
        $verb = $this->isMysql() ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
        $stmt = $this->pdo->prepare(
            $verb . ' INTO assistant_actions (project_id, user_id, suggestion_key, action)
             VALUES (:project_id, :user_id, :suggestion_key, :action)'
        );
        $stmt->execute([
            'project_id' => $projectId,
            'user_id' => $userId > 0 ? $userId : null,
            'suggestion_key' => $key,
            'action' => $action,
        ]);
    }

    /** @return array<string,string> suggestion_key => latest recorded action */
    public function assistantActions(int $projectId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT suggestion_key, action FROM assistant_actions WHERE project_id = :project_id ORDER BY id ASC'
        );
        $stmt->execute(['project_id' => $projectId]);
        $out = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $out[(string) $row['suggestion_key']] = (string) $row['action'];
        }
        return $out;
    }
}
