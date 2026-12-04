<?php
declare(strict_types=1);

namespace Araye;

use PDO;
use PDOException;

final class Database {
    private static ?PDO $pdo = null;

    public static function connect(?array $config = null): PDO {
        if (self::$pdo instanceof PDO) return self::$pdo;
        $cfg = $config ?? (require dirname(__DIR__) . '/config/config.php');
        $d = $cfg['db'];
        $driver = $d['driver'] ?? 'mysql';
        if ($driver !== 'mysql' && $driver !== 'mariadb') {
            throw new \RuntimeException('This standalone PHP target uses MySQL/MariaDB via PDO.');
        }
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $d['host'], $d['port'], $d['database'], $d['charset'] ?? 'utf8mb4'
        );
        try {
            self::$pdo = new PDO($dsn, (string)$d['username'], (string)$d['password'], $d['options'] ?? []);
            self::$pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
            return self::$pdo;
        } catch (PDOException $e) {
            Logger::error('DB connect failed: ' . $e->getMessage());
            throw new \RuntimeException('Database connection failed.', 0, $e);
        }
    }

    public static function ping(): bool {
        try { self::connect()->query('SELECT 1'); return true; }
        catch (\Throwable) { return false; }
    }

    public static function transaction(callable $fn): mixed {
        $pdo = self::connect();
        $pdo->beginTransaction();
        try { $r = $fn($pdo); $pdo->commit(); return $r; }
        catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
}

final class Logger {
    public static function error(string $message): void {
        $cfg = require dirname(__DIR__) . '/config/config.php';
        $dir = $cfg['storage']['logs'] ?? dirname(__DIR__) . '/storage/logs';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        // Never log secrets. Keep messages short; callers must not pass secrets.
        @file_put_contents($dir . '/error.log', date('c') . ' ' . $message . "\n", FILE_APPEND | LOCK_EX);
    }
}
