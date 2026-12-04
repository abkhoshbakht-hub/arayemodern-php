<?php
declare(strict_types=1);

namespace Araye;

final class Security {
    public static function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    public static function json(mixed $v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR); }

    public static function randomToken(int $bytes = 32): string { return bin2hex(random_bytes($bytes)); }
    public static function hashPassword(string $password): string { return password_hash($password, PASSWORD_DEFAULT); }
    public static function verifyPassword(string $password, string $hash): bool { return password_verify($password, $hash); }

    public static function sameOrigin(?string $origin, ?string $host): bool {
        if ($origin === null || $origin === '') return true;
        $h = parse_url($origin, PHP_URL_HOST); $p = parse_url($origin, PHP_URL_PORT);
        $hostNoPort = $host ? preg_replace('/:\d+$/', '', $host) : '';
        $originHost = $h . ($p ? ':' . $p : '');
        return strcasecmp($originHost, (string)$host) === 0 || strcasecmp((string)$h, $hostNoPort) === 0;
    }

    public static function clientIp(): string {
        // Do not trust spoofable X-Forwarded-For unless a trusted proxy is configured; keep simple for shared hosting.
        return $_SERVER['REMOTE_ADDR'] ?? '';
    }

    public static function startSession(): void {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        $cfg = require dirname(__DIR__) . '/config/config.php';
        $s = $cfg['session'];
        $lifetime = (int)($s['lifetime'] ?? 28800);
        $sameSite = in_array($s['samesite'] ?? 'Lax', ['Lax','Strict'], true) ? $s['samesite'] : 'Lax';
        $secure = (bool)($s['secure'] ?? true) && self::isHttps(); // Secure only on HTTPS; local HTTP still works.

        // Harden BEFORE session_start. Safe on local HTTP; not weakening security.
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.use_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', $sameSite);
        ini_set('session.cookie_secure', $secure ? '1' : '0');
        ini_set('session.gc_maxlifetime', (string)$lifetime);
        ini_set('session.sid_length', '48');
        ini_set('session.sid_bits_per_character', '6');
        // never rewrite IDs into URLs; never expose PHP errors publicly.
        ini_set('url_rewriter.tags', '');
        ini_set('display_errors', '0');
        ini_set('display_startup_errors', '0');
        ini_set('log_errors', '1');
        ini_set('html_errors', '0');
        ini_set('expose_php', '0');

        session_name($s['name'] ?? 'am_php_session');
        session_set_cookie_params([
            'lifetime' => $lifetime,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => $sameSite,
        ]);
        session_start();
    }

    public static function isHttps(): bool {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') return true;
        return (int)($_SERVER['SERVER_PORT'] ?? 80) === 443;
    }

    public static function csrfToken(): string {
        self::startSession();
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = self::randomToken(32);
        return $_SESSION['csrf'];
    }

    public static function csrfValid(?string $token): bool {
        self::startSession();
        return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
    }
}

final class RateLimiter {
    /** File-based sliding window; works on shared hosting. Not a full CAPTCHA. Atomic LOCK_EX; expired entries pruned. */

    public static function isBlocked(string $bucket, string $key, int $max, int $windowSeconds, ?string $storageDir = null): bool {
        $file = self::file($bucket, $key, $storageDir);
        $now = time();
        // prune expired + rewrite atomically (cleanup)
        $hits = self::prune($file, $now, $windowSeconds);
        return count($hits) >= $max;
    }

    /** Record a failure only after authentication failure. */
    public static function recordFailure(string $bucket, string $key, int $windowSeconds, ?string $storageDir = null): void {
        self::append($bucket, $key, $windowSeconds, $storageDir);
    }

    /** Clear/reset counter for this bucket+key (e.g. on successful login). */
    public static function clear(string $bucket, string $key, ?string $storageDir = null): void {
        $file = self::file($bucket, $key, $storageDir);
        if (is_file($file)) @unlink($file);
    }

    /** Backward-compatible helper for public endpoints. */
    public static function tooMany(string $bucket, string $key, int $max, int $windowSeconds, ?string $storageDir = null): bool {
        if (self::isBlocked($bucket, $key, $max, $windowSeconds, $storageDir)) return true;
        self::append($bucket, $key, $windowSeconds, $storageDir);
        return false;
    }

    private static function append(string $bucket, string $key, int $windowSeconds, ?string $storageDir): void {
        $file = self::file($bucket, $key, $storageDir);
        $dir = dirname($file); if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $now = time();
        $h = @fopen($file, 'c+');
        if ($h === false) return; // fail-open for availability; not a security guarantee. (login still protected by Auth)
        if (flock($h, LOCK_EX)) {
            $hits = self::read($h); $hits = self::clean($hits, $now, $windowSeconds);
            $hits[] = $now;
            rewind($h); @ftruncate($h, 0); @fwrite($h, json_encode(array_values($hits))); @fflush($h);
            flock($h, LOCK_UN);
        }
        fclose($h);
    }

    /** @return array<int,int> */
    private static function prune(string $file, int $now, int $windowSeconds): array {
        $dir = dirname($file); if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $h = @fopen($file, 'c+');
        if ($h === false) return [];
        $out = [];
        if (flock($h, LOCK_EX)) {
            $hits = self::clean(self::read($h), $now, $windowSeconds);
            $out = $hits;
            rewind($h); @ftruncate($h, 0); @fwrite($h, json_encode(array_values($hits))); @fflush($h);
            flock($h, LOCK_UN);
        }
        fclose($h); return $out;
    }

    /** @return array<int,int> */
    private static function read($h): array {
        rewind($h); $raw = stream_get_contents($h); if ($raw === false || trim($raw) === '') return [];
        $hits = json_decode($raw, true); return is_array($hits) ? $hits : [];
    }

    /** @param array<int,mixed> $hits @return array<int,int> */
    private static function clean(array $hits, int $now, int $windowSeconds): array {
        return array_values(array_filter(array_map('intval', $hits), fn($t) => $t > $now - $windowSeconds));
    }

    private static function file(string $bucket, string $key, ?string $storageDir): string {
        $dir = $storageDir ?? (dirname(__DIR__, 2) . '/storage/ratelimit');
        return $dir . '/' . sha1($bucket . '|' . $key) . '.json';
    }
}
