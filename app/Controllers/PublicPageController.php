<?php
declare(strict_types=1);

namespace Araye\Controllers;

use Araye\Database;
use Araye\Logger;
use Araye\PageRules;
use Araye\Repositories\PageRepository;
use Araye\Services\PublicPageService;
use PDO;

/** Public managed page controller: /content/{lang}/{slug}. Only published + translation. No drafts/archived. No DB errors to client. */
final class PublicPageController {
    public static function handle(string $lang, string $slug, ?PDO $db = null, ?string $siteUrl = null): void {
        // strict validation; no path traversal; no invalid UTF-8.
        if (!PageRules::isValidLang($lang) || !PageRules::isValidSlug($slug) || !mb_check_encoding($lang, 'UTF-8') || !mb_check_encoding($slug, 'UTF-8')) {
            self::notFound(); return;
        }

        $siteUrl = rtrim((string)($siteUrl ?? self::siteUrl()), '/');

        try {
            $pdo = $db ?? Database::connect();
        } catch (\Throwable $e) {
            Logger::error('public page db connect: ' . $e->getMessage());
            self::unavailable(); return;
        }

        try {
            $repo = new PageRepository($pdo);
            $page = $repo->findPublishedByLangSlug($lang, $slug);
        } catch (\Throwable $e) {
            Logger::error('public page query: ' . $e->getMessage());
            self::unavailable(); return;
        }

        if (!$page) { self::notFound(); return; } // no detail reveal; no cache.
        $meta = PublicPageService::safeJson((string)($page['meta_json'] ?? '{}'));
        $fullHtml = isset($meta['full_html']) && is_string($meta['full_html']) && $meta['full_html'] !== '' ? $meta['full_html'] : '';
        $html = $fullHtml !== '' ? PublicPageService::renderFullHtml($fullHtml) : PublicPageService::render($page, $siteUrl);
        self::send(200, $html, 'text/html; charset=utf-8');
    }

    public const PUBLISHED = 'published';
    public const NOT_FOUND = 'not_found';
    public const UNAVAILABLE = 'unavailable';

    /**
     * Small controlled API for router integration (Phase 9D).
     * Returns 'published' | 'not_found' | 'unavailable'.
     * - 'not_found' / 'unavailable': NO exit, NO http_response_code, NO HTTP output.
     * - 'published': sends 200 response ONLY after full-document validity is verified.
     * Reuses existing PageRepository + PublicPageService; no duplicated published logic; no sanitization of full_html.
     */
    public static function renderPublished(string $lang, string $slug): string {
        if (!PageRules::isValidLang($lang) || !PageRules::isValidSlug($slug) || !mb_check_encoding($lang, 'UTF-8') || !mb_check_encoding($slug, 'UTF-8')) {
            return self::NOT_FOUND;
        }

        try {
            $pdo = Database::connect();
        } catch (\Throwable $e) {
            self::logQuietly('renderPublished db connect: ' . $e->getMessage());
            return self::UNAVAILABLE;
        }

        try {
            $page = (new PageRepository($pdo))->findPublishedByLangSlug($lang, $slug);
        } catch (\Throwable $e) {
            self::logQuietly('renderPublished query: ' . $e->getMessage());
            return self::UNAVAILABLE;
        }

        if (!$page) return self::NOT_FOUND;                 // no published + translated record
        if (!PageRepository::isPublic($page)) return self::NOT_FOUND; // never leak draft/archived

        try {
            $meta = PublicPageService::safeJson((string)($page['meta_json'] ?? '{}'));
            $fullHtml = isset($meta['full_html']) && is_string($meta['full_html']) ? $meta['full_html'] : '';
            if (!self::isValidFullHtml($fullHtml)) return self::UNAVAILABLE; // published but invalid/processing error
            $html = PublicPageService::renderFullHtml($fullHtml);           // raw trusted original; no sanitizer
            self::send(200, $html, 'text/html; charset=utf-8', false);      // send only after full verification
            return self::PUBLISHED;
        } catch (\Throwable $e) {
            self::logQuietly('renderPublished render: ' . $e->getMessage());
            return self::UNAVAILABLE;
        }
    }

    /** Full-document validity check. Does not alter output. */
    private static function isValidFullHtml(string $html): bool {
        if (trim($html) === '') return false;
        if (!mb_check_encoding($html, 'UTF-8')) return false;
        $lower = strtolower($html);
        if (!str_contains($lower, '<html') || !str_contains($lower, '<body')) return false;
        $prev = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument('1.0', 'UTF-8');
            $ok = @$dom->loadHTML('<?xml encoding="UTF-8"?>' . $html);
            libxml_clear_errors();
            return $ok && $dom->getElementsByTagName('body')->length > 0;
        } catch (\Throwable) { return false; }
        finally { libxml_use_internal_errors($prev); }
    }

    private static function logQuietly(string $message): void {
        try { Logger::error($message); } catch (\Throwable) { /* logging must never break fallback */ }
    }

    public static function notFound(): void { self::send(404, self::errorPage('صفحه یافت نشد', 'Page not found'), 'text/html; charset=utf-8'); }

    public static function unavailable(): void { self::send(503, self::errorPage('خدمت موقتاً در دسترس نیست', 'Service temporarily unavailable'), 'text/html; charset=utf-8'); }

    private static function send(int $status, string $body, string $contentType, bool $exit = true): void {
        http_response_code($status);
        header('Content-Type: ' . $contentType);
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Content-Security-Policy: default-src \'self\'; script-src \'self\'; style-src \'self\' \'unsafe-inline\'; img-src \'self\' data: https:; font-src \'self\'; connect-src \'self\'; frame-src https://www.google.com https://maps.google.com; base-uri \'self\'; form-action \'self\'');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0'); // no stale draft; status applied next request.
        header('Pragma: no-cache'); header('Expires: 0');
        if ($status !== 200) header('X-Robots-Tag: noindex');
        // no session, no PHP errors, no internals. no X-Robots header needed (noindex via meta when relevant; 404/503 not indexable by default).
        echo $body; if ($exit) exit;
    }

    private static function errorPage(string $fa, string $en): string {
        return '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>' . \Araye\Security::h($fa) . '</title><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><main><h1>' . \Araye\Security::h($fa) . '</h1><p>' . \Araye\Security::h($en) . '</p></main></body></html>';
    }

    private static function siteUrl(): string {
        try { $cfg = require dirname(__DIR__, 2) . '/config/config.php'; return (string)($cfg['app']['url'] ?? 'http://localhost'); }
        catch (\Throwable) { return 'http://localhost'; }
    }
}
