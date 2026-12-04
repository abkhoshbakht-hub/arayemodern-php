<?php
declare(strict_types=1);
/**
 * Minimal migration runner. PHP-only. No Node/Python. Idempotent via schema_migrations.
 * Usage (CLI on cPanel/terminal): php database/migrate.php
 * On shared hosting without CLI, expose an admin-only migration action; do NOT expose publicly.
 */
require __DIR__ . '/../app/autoload.php';
$cfg = require __DIR__ . '/../config/config.php';
$db = \Araye\Database::connect($cfg);

$db->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
  version VARCHAR(120) PRIMARY KEY,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

$files = glob(__DIR__ . '/migrations/*.sql') ?: [];
sort($files, SORT_NATURAL);
foreach ($files as $file) {
    $version = basename($file, '.sql');
    $applied = $db->prepare('SELECT 1 FROM schema_migrations WHERE version=?');
    $applied->execute([$version]);
    if ($applied->fetch()) { echo "skip {$version}\n"; continue; }
    $sql = file_get_contents($file);
    if ($sql === false) { fwrite(STDERR, "Cannot read {$file}\n"); exit(1); }
    // NOTE: MySQL DDL cannot always roll back. Run on empty/test DB first; backup real DB.
    // Split on semicolons at line ends. Schema has no procedures/triggers.
    $statements = array_filter(array_map('trim', preg_split('/;\s*\n/', $sql) ?: []), fn($s) => $s !== '' && !str_starts_with($s, '--'));
    foreach ($statements as $stmt) {
        // Remove leading SQL comments on a statement.
        $stmt = preg_replace('/^\s*--.*$/m', '', $stmt) ?? $stmt;
        if (trim($stmt) === '') continue;
        $db->exec($stmt);
    }
    $ins = $db->prepare('INSERT INTO schema_migrations (version) VALUES (?)');
    $ins->execute([$version]);
    echo "applied {$version}\n";
}
echo "migrations done\n";
