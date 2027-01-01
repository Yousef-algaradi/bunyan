<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

final class Migrator
{
    /** @param array<string,mixed> $config */
    public function __construct(private array $config)
    {
    }

    /** @return string[] Applied migration names. */
    public function migrate(): array
    {
        $driver = (string) ($this->config['connection'] ?? 'mysql');
        if ($driver === 'mysql') {
            $this->createMysqlDatabase();
        }
        $pdo = Database::connection($this->config);
        $this->ensureMigrationTable($pdo, $driver);

        $files = glob(dirname(__DIR__, 2) . '/database/migrations/*.' . $driver . '.sql') ?: [];
        sort($files, SORT_STRING);
        $applied = [];
        $check = $pdo->prepare('SELECT COUNT(*) FROM schema_migrations WHERE migration = :migration');
        $record = $pdo->prepare('INSERT INTO schema_migrations (migration) VALUES (:migration)');

        foreach ($files as $file) {
            $name = basename($file);
            $check->execute(['migration' => $name]);
            if ((int) $check->fetchColumn() > 0) {
                continue;
            }
            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new RuntimeException('Cannot read migration: ' . $name);
            }
            foreach ($this->statements($sql) as $statement) {
                $pdo->exec($statement);
            }
            $record->execute(['migration' => $name]);
            $applied[] = $name;
        }
        return $applied;
    }

    public function tableExists(PDO $pdo, string $table): bool
    {
        $driver = (string) ($this->config['connection'] ?? 'mysql');
        if ($driver === 'sqlite') {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = :table");
            $stmt->execute(['table' => $table]);
            return (int) $stmt->fetchColumn() > 0;
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table');
        $stmt->execute(['table' => $table]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function createMysqlDatabase(): void
    {
        $database = (string) $this->config['database'];
        if (!preg_match('/^[A-Za-z0-9_]+$/', $database)) {
            throw new RuntimeException('Invalid database name.');
        }
        $server = Database::serverConnection($this->config);
        $server->exec("CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    private function ensureMigrationTable(PDO $pdo, string $driver): void
    {
        if ($driver === 'sqlite') {
            $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (id INTEGER PRIMARY KEY AUTOINCREMENT, migration VARCHAR(190) NOT NULL UNIQUE, applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
            return;
        }
        $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, migration VARCHAR(190) NOT NULL UNIQUE, applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    /** @return string[] */
    private function statements(string $sql): array
    {
        $lines = [];
        foreach (preg_split('/\r\n|\r|\n/', $sql) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '--')) {
                continue;
            }
            $lines[] = $line;
        }
        $parts = array_map('trim', explode(';', implode("\n", $lines)));
        return array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));
    }
}
