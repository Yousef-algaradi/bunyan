<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use PDOException;

/**
 * Server-side throttling for login and registration.
 *
 * The previous lock lived only in the PHP session, so an attacker could
 * bypass it by simply dropping the session cookie. Counters now live in the
 * database keyed by a SHA-256 hash of (action + email + IP) — no raw email
 * or IP address is stored. If the table does not exist yet (upgrade pending)
 * every method fails open and the session lock remains as a fallback, so
 * sign-in never breaks before the migration is applied.
 */
final class LoginThrottle
{
    public const MAX_FAILURES = 5;
    public const LOCK_SECONDS = 900;      // 15 minutes
    public const WINDOW_SECONDS = 900;    // failures older than this reset
    public const REGISTER_MAX = 5;
    public const REGISTER_WINDOW = 3600;  // 5 registrations per IP per hour

    public function __construct(private PDO $pdo)
    {
    }

    public static function clientIp(): string
    {
        // REMOTE_ADDR only: forwarding headers are attacker-controlled on
        // shared hosting unless a trusted proxy overwrites them.
        return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    }

    public function loginLocked(string $email, string $ip): bool
    {
        return $this->lockedUntil($this->key('login', strtolower(trim($email)), $ip)) > time();
    }

    public function recordLoginFailure(string $email, string $ip): void
    {
        $this->record($this->key('login', strtolower(trim($email)), $ip), self::MAX_FAILURES, self::WINDOW_SECONDS, self::LOCK_SECONDS);
    }

    public function clearLoginFailures(string $email, string $ip): void
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM login_attempts WHERE throttle_key = :key');
            $stmt->execute(['key' => $this->key('login', strtolower(trim($email)), $ip)]);
        } catch (PDOException) {
            // Table not migrated yet; nothing to clear.
        }
    }

    /** Returns true when this IP has registered too often recently. */
    public function registerLocked(string $ip): bool
    {
        return $this->lockedUntil($this->key('register', '', $ip)) > time();
    }

    public function recordRegistration(string $ip): void
    {
        $this->record($this->key('register', '', $ip), self::REGISTER_MAX, self::REGISTER_WINDOW, self::REGISTER_WINDOW);
    }

    private function key(string $action, string $subject, string $ip): string
    {
        return hash('sha256', $action . '|' . $subject . '|' . $ip);
    }

    private function lockedUntil(string $key): int
    {
        try {
            $stmt = $this->pdo->prepare('SELECT locked_until FROM login_attempts WHERE throttle_key = :key LIMIT 1');
            $stmt->execute(['key' => $key]);
            $value = $stmt->fetchColumn();
            return $value === false ? 0 : (int) $value;
        } catch (PDOException) {
            return 0;
        }
    }

    private function record(string $key, int $maxAttempts, int $windowSeconds, int $lockSeconds): void
    {
        $now = time();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT attempts, locked_until, last_attempt_at FROM login_attempts WHERE throttle_key = :key LIMIT 1'
            );
            $stmt->execute(['key' => $key]);
            $row = $stmt->fetch();
            if (!is_array($row)) {
                $insert = $this->pdo->prepare(
                    'INSERT INTO login_attempts (throttle_key, attempts, locked_until, last_attempt_at)
                     VALUES (:key, 1, 0, :now)'
                );
                $insert->execute(['key' => $key, 'now' => $now]);
                return;
            }
            $attempts = (int) $row['attempts'];
            if ($now - (int) $row['last_attempt_at'] > $windowSeconds && (int) $row['locked_until'] <= $now) {
                $attempts = 0;
            }
            $attempts++;
            $lockedUntil = (int) $row['locked_until'];
            if ($attempts >= $maxAttempts) {
                $lockedUntil = $now + $lockSeconds;
                $attempts = 0;
            }
            $update = $this->pdo->prepare(
                'UPDATE login_attempts SET attempts = :attempts, locked_until = :locked, last_attempt_at = :now
                 WHERE throttle_key = :key'
            );
            $update->execute(['attempts' => $attempts, 'locked' => $lockedUntil, 'now' => $now, 'key' => $key]);
        } catch (PDOException) {
            // Fail open pre-migration; the session lock still applies.
        }
    }
}
