<?php
declare(strict_types=1);
/** Standalone RateLimiter test; no MySQL. Outputs only inside this project. */
require dirname(__DIR__) . '/app/autoload.php';
require dirname(__DIR__) . '/app/Security.php';

use Araye\RateLimiter;

function check(bool $cond, string $msg): void { if (!$cond) { fwrite(STDERR, "FAIL: {$msg}\n"); exit(1); } echo "OK: {$msg}\n"; }

$dir = __DIR__ . '/../storage/ratelimit-test-' . bin2hex(random_bytes(4));
@mkdir($dir, 0775, true);
$bucket = 'admin_login_failed';
$key = hash('sha256', "127.0.0.1\0" . mb_strtolower(' Owner ', 'UTF-8'));
$max = 5; $window = 900;

check(!RateLimiter::isBlocked($bucket, $key, $max, $window, $dir), 'not blocked initially');
for ($i = 1; $i <= $max; $i++) { RateLimiter::recordFailure($bucket, $key, $window, $dir); }
check(RateLimiter::isBlocked($bucket, $key, $max, $window, $dir), 'blocked after N failures');
RateLimiter::clear($bucket, $key, $dir);
check(!RateLimiter::isBlocked($bucket, $key, $max, $window, $dir), 'clear resets');

// expired cleanup
$files = glob($dir . '/*.json') ?: [];
$file = $dir . '/' . sha1($bucket . '|' . $key) . '.json';
file_put_contents($file, json_encode(array_fill(0, $max + 3, time() - ($window + 60))));
check(!RateLimiter::isBlocked($bucket, $key, $max, $window, $dir), 'expired hits pruned');
$after = json_decode((string)file_get_contents($file), true);
check(is_array($after) && count($after) === 0, 'expired file cleaned');

// record failure after check only pattern used by AdminController
RateLimiter::clear($bucket, $key, $dir);
RateLimiter::recordFailure($bucket, $key, $window, $dir);
check(count(json_decode((string)file_get_contents($file), true) ?: []) === 1, 'single failure recorded');
RateLimiter::clear($bucket, $key, $dir);
check(!is_file($file) || count(json_decode((string)file_get_contents($file), true) ?: []) === 0, 'clear on success');

// cleanup test dir
foreach (glob($dir . '/*') ?: [] as $f) @unlink($f);
@rmdir($dir);
echo "RATE LIMITER TESTS PASSED\n";
