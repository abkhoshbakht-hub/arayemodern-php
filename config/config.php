<?php
declare(strict_types=1);

/**
 * Environment-driven configuration. No secrets are hardcoded.
 * Copy .env.example to .env OUTSIDE public/ and never commit it.
 */
$root = dirname(__DIR__);
$envFile = $root . '/.env';
if (is_file($envFile) && is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k); $v = trim($v, " \t\"'");
        if ($k !== '' && getenv($k) === false) putenv($k . '=' . $v);
    }
}

if (!function_exists('envv')) {
    function envv(string $key, ?string $default = null): ?string {
        $v = getenv($key);
        return $v === false || $v === '' ? $default : $v;
    }
}

return [
    'app' => [
        'env' => envv('APP_ENV', 'production'),
        'debug' => filter_var(envv('APP_DEBUG', '0'), FILTER_VALIDATE_BOOL),
        'url' => rtrim((string)envv('APP_URL', 'http://localhost'), '/'),
        'default_lang' => envv('DEFAULT_LANG', 'fa'),
        'langs' => ['fa', 'en', 'ar'],
    ],
    'db' => [
        'driver' => envv('DB_DRIVER', 'mysql'),
        'host' => envv('DB_HOST', '127.0.0.1'),
        'port' => (int)envv('DB_PORT', '3306'),
        'database' => envv('DB_DATABASE', 'arayemodern_php'),
        'username' => envv('DB_USERNAME', ''),
        'password' => envv('DB_PASSWORD', ''),
        'charset' => envv('DB_CHARSET', 'utf8mb4'),
        'options' => [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ],
    ],
    'session' => [
        'name' => envv('SESSION_NAME', 'am_php_session'),
        'secure' => filter_var(envv('SESSION_SECURE', '1'), FILTER_VALIDATE_BOOL),
        'samesite' => envv('SESSION_SAMESITE', 'Lax'),
        'lifetime' => (int)envv('SESSION_LIFETIME', '28800'),
    ],
    'storage' => [
        'path' => $root . '/storage',
        'uploads' => $root . '/storage/uploads',
        'logs' => $root . '/storage/logs',
    ],
];
