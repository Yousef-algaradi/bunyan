<?php
declare(strict_types=1);

return [
    'name' => env_value('APP_NAME', 'BUNYAN'),
    'env' => env_value('APP_ENV', 'local'),
    'debug' => env_bool('APP_DEBUG', false),
    'url' => rtrim((string) env_value('APP_URL', 'http://localhost:8000/bunyan-v2/public'), '/'),
    'session_name' => env_value('SESSION_NAME', 'bunyan_session'),
    'session_secure' => env_bool('SESSION_SECURE', false),
    // Idle timeout for signed-in sessions, in seconds (default 4 hours).
    'session_idle_timeout' => max(300, (int) env_value('SESSION_IDLE_TIMEOUT', '14400')),
    // Public self-registration. Keep true locally; set false on public
    // hosting so strangers cannot create accounts (admin creates users).
    'allow_registration' => env_bool('ALLOW_REGISTRATION', true),
    'database' => [
        'connection' => env_value('DB_CONNECTION', 'mysql'),
        'host' => env_value('DB_HOST', '127.0.0.1'),
        'port' => (int) env_value('DB_PORT', '3306'),
        'database' => env_value('DB_DATABASE', 'bunyan_v2'),
        'username' => env_value('DB_USERNAME', 'root'),
        'password' => env_value('DB_PASSWORD', ''),
    ],
];
