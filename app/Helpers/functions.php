<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function env_value(string $key, ?string $default = null): ?string
{
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    return $value === false || $value === null || $value === '' ? $default : (string) $value;
}

function env_bool(string $key, bool $default = false): bool
{
    $value = env_value($key);
    if ($value === null) {
        return $default;
    }
    return filter_var($value, FILTER_VALIDATE_BOOL);
}

function money(mixed $amount, string $currency = ''): string
{
    $formatted = number_format((float) $amount, 2, '.', ',');
    return $currency === '' ? $formatted : $formatted . ' ' . $currency;
}

function num(mixed $value, int $decimals = 2): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    return number_format((float) $value, $decimals, '.', ',');
}

/** Escape LIKE wildcards so user search text matches literally. */
function like_escape(string $value): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
}
