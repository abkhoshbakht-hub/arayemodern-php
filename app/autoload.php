<?php
declare(strict_types=1);
// Minimal PSR-4-style autoloader for Araye\ classes. No Composer required.
spl_autoload_register(function (string $class): void {
    $prefix = 'Araye\\';
    if (!str_starts_with($class, $prefix)) return;
    $relative = substr($class, strlen($prefix));
    $file = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) require $file;
});
