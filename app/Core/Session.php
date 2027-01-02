<?php
declare(strict_types=1);

namespace App\Core;

final class Session
{
    /** @param array<string,mixed> $config */
    public static function start(array $config): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
        session_name((string) ($config['session_name'] ?? 'bunyan_session'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            // Secure whenever configured OR the request already arrived via
            // HTTPS, so a forgotten SESSION_SECURE cannot leak the cookie.
            'secure' => (bool) ($config['session_secure'] ?? false) || $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    /**
     * Sign out sessions idle longer than $timeoutSeconds. Called centrally
     * from the front controller; activity timestamp refreshes each request.
     */
    /** @param array<string,mixed> $config */
    public static function enforceIdleTimeout(int $timeoutSeconds, array $config = []): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['user_id'])) {
            return;
        }
        $now = time();
        $last = (int) ($_SESSION['last_activity_at'] ?? 0);
        if ($last > 0 && $now - $last > $timeoutSeconds) {
            self::destroy();
            self::start($config !== [] ? $config : ['session_name' => session_name() ?: 'bunyan_session']);
            self::flash('error', 'انتهت جلستك بسبب عدم النشاط. سجّل الدخول مرة أخرى.');
            return;
        }
        $_SESSION['last_activity_at'] = $now;
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool) $params['secure'], (bool) $params['httponly']);
            session_destroy();
        }
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf_token'];
    }

    public static function validateCsrf(?string $token): bool
    {
        return is_string($token) && isset($_SESSION['_csrf_token']) && hash_equals((string) $_SESSION['_csrf_token'], $token);
    }

    public static function rotateCsrf(): void
    {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }

    public static function flash(string $key, string $message): void
    {
        $_SESSION['_flash'][$key] = $message;
    }

    public static function pullFlash(string $key): ?string
    {
        $message = $_SESSION['_flash'][$key] ?? null;
        unset($_SESSION['_flash'][$key]);
        return is_string($message) ? $message : null;
    }

    /**
     * Remember submitted form values after a validation error so correct
     * fields are not wiped. Passwords and CSRF tokens are never stored.
     *
     * @param array<string,mixed> $input
     */
    public static function flashOldInput(array $input): void
    {
        $old = [];
        foreach ($input as $key => $value) {
            if (!is_string($key) || str_contains(strtolower($key), 'password') || $key === '_csrf_token') {
                continue;
            }
            if (is_string($value) || is_numeric($value)) {
                $old[$key] = (string) $value;
            }
        }
        $_SESSION['_old_input'] = $old;
    }

    /** @return array<string,string> */
    public static function pullOldInput(): array
    {
        $old = $_SESSION['_old_input'] ?? [];
        unset($_SESSION['_old_input']);
        return is_array($old) ? $old : [];
    }
}
