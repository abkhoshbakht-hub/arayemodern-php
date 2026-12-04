<?php
declare(strict_types=1);
// Permanent local PHP built-in server router. Serves real files in public/; sends app paths to public/index.php. No DB/frontend changes.
$public = realpath(__DIR__ . '/public');
$publicRoot = realpath(__DIR__ . '/public') ?: (__DIR__ . '/public'); $front = realpath($publicRoot . '/index.php') ?: ($publicRoot . '/index.php'); $public = $publicRoot;
if ($public === false) { http_response_code(500); return true; }
$path = rawurldecode((string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));
if (str_contains($path, "\0") || !mb_check_encoding($path, 'UTF-8') || preg_match('#(^|/)\.\.(/|$)#', $path)) { http_response_code(404); return true; }
if ($path === '/' || $path === '') { return false; }
// Phase 9D: /fa/about only. DB published -> PublicPageController; not_found/unavailable -> existing safe static fallback.
if ($path === '/fa/about') {
    require_once __DIR__ . '/app/autoload.php';
    $status = \Araye\Controllers\PublicPageController::renderPublished('fa', 'about');
    if ($status === \Araye\Controllers\PublicPageController::PUBLISHED) return true; // response already sent
    // 'not_found' | 'unavailable': no output sent; fall through to public/fa/about.html below.
}
$rel = ltrim($path, '/');
$safe = realpath($public . '/' . $rel);
$inside = $safe !== false && ($safe === $public || str_starts_with($safe, $public . DIRECTORY_SEPARATOR));
if ($inside && is_file($safe)) { return false; }
// dynamic paths -> existing Front Controller (unchanged).
if (str_starts_with($path, '/content/') || str_starts_with($path, '/api/') || str_starts_with($path, '/admin')) { require $front; return true; }
// clean local URLs for .html pages; Apache uses public/.htaccess; built-in needs this.
if (!str_contains(basename($rel), '.')) {
    $html = realpath($public . '/' . $rel . '.html');
    if ($html !== false && str_starts_with($html, $public . DIRECTORY_SEPARATOR) && is_file($html)) { header('Content-Type: text/html; charset=utf-8'); readfile($html); return true; }
}
if ($inside && is_dir($safe)) { return false; }
if (is_file($front)) { require $front; return true; }
http_response_code(404); return true;

