<?php
declare(strict_types=1);
/**
 * Admin entry called by public/index.php for /admin*.
 * Keep admin OUTSIDE public; no direct static access. Server-side auth + CSRF + RBAC in AdminController.
 */
require dirname(__DIR__) . '/app/autoload.php';

// Never expose PHP errors/internal info in public admin responses; log server-side only.
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
ini_set('html_errors', '0');

$uri = rawurldecode((string)(parse_url($_SERVER['REQUEST_URI'] ?? '/admin', PHP_URL_PATH) ?: '/admin'));
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

\Araye\Controllers\AdminController::handle($uri, $method);
