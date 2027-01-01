<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

final class Database
{
    private static ?PDO $connection = null;

    /** @param array<string,mixed> $config */
    public static function connection(array $config): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $driver = (string) ($config['connection'] ?? 'mysql');
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        if ($driver === 'sqlite') {
            $database = (string) ($config['database'] ?? ':memory:');
            if ($database !== ':memory:' && !str_starts_with($database, '/') && !preg_match('/^[A-Za-z]:[\\\\\/]/', $database)) {
                $database = dirname(__DIR__, 2) . '/' . ltrim($database, '/');
            }
            self::$connection = new PDO('sqlite:' . $database, null, null, $options);
            self::$connection->exec('PRAGMA foreign_keys = ON');
            return self::$connection;
        }

        if ($driver !== 'mysql') {
            throw new RuntimeException('Unsupported database connection: ' . $driver);
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            (string) $config['host'],
            (int) $config['port'],
            (string) $config['database']
        );
        self::$connection = new PDO($dsn, (string) $config['username'], (string) $config['password'], $options);
        return self::$connection;
    }

    /** @param array<string,mixed> $config */
    public static function serverConnection(array $config): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', (string) $config['host'], (int) $config['port']);
        return new PDO($dsn, (string) $config['username'], (string) $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    public static function reset(): void
    {
        self::$connection = null;
    }
}
