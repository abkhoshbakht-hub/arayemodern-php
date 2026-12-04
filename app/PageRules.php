<?php
declare(strict_types=1);

namespace Araye;

/** Slug/language validation. No user input trusted. */
final class PageRules {
    public const LANGS = ['fa', 'en', 'ar'];
    public const STATUSES = ['draft', 'published', 'archived'];
    public const PAGE_TYPES = ['page', 'home', 'about', 'services', 'industries', 'machinery', 'vessels', 'projects', 'quality', 'exhibitions', 'contact', 'quote', 'custom'];

    public static function isValidLang(string $lang): bool { return in_array($lang, self::LANGS, true); }

    /** Slug: lowercase ASCII, 1-190, letters/digits + single hyphens, no leading/trailing hyphen. */
    public static function isValidSlug(string $slug): bool {
        if ($slug === '' || mb_strlen($slug) > 190) return false;
        return (bool)preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug);
    }

    public static function isValidStatus(string $status): bool { return in_array($status, self::STATUSES, true); }
    public static function isValidPageType(string $type): bool { return in_array($type, self::PAGE_TYPES, true) || $type === 'page'; }

    public static function normalizeSlug(string $slug): string { return mb_strtolower(trim($slug), 'UTF-8'); }
}

/** Conservative HTML sanitizer. Prevents script execution in stored page content. Not a substitute for output escaping on public site. */
final class HtmlSanitizer {
    private const ALLOWED_TAGS = '<p><br><strong><em><b><i><u><s><ul><ol><li><h1><h2><h3><h4><blockquote><a><img><table><thead><tbody><tfoot><tr><th><td><pre><code><span><div><hr>';

    public static function clean(string $html): string {
        // remove dangerous containers entirely.
        $html = preg_replace('~<\s*(script|style|iframe|object|embed|applet|form|input|button|textarea|select|option|svg|math|link|meta|base)\b[^>]*>.*?<\s*/\s*\1\s*>~is', '', $html) ?? $html;
        $html = preg_replace('~<\s*(script|style|iframe|object|embed|applet|form|input|button|textarea|select|option|svg|math|link|meta|base)\b[^>]*/?>~is', '', $html) ?? $html;
        // strip disallowed tags.
        $html = strip_tags($html, self::ALLOWED_TAGS);
        // remove event handlers.
        $html = preg_replace('/\s+on[a-z]+\s*=\s*("([^"]*)"|\'([^\']*)\'|[^\s>]+)/i', '', $html) ?? $html;
        // sanitize href/src schemes.
        $html = preg_replace_callback('/\s(href|src)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', function ($m) {
            $attr = strtolower($m[1]); $raw = $m[3] ?? $m[4] ?? $m[5] ?? '';
            $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $lower = strtolower(preg_replace('/\s+/', '', $decoded) ?? '');
            if (str_starts_with($lower, 'javascript:') || str_starts_with($lower, 'vbscript:') || str_starts_with($lower, 'data:text/html') || str_starts_with($lower, 'data:image/svg')) {
                return ' ' . $attr . '=""';
            }
            // block scheme-relative + javascript-like in img src; allow http/https/relative/mailto/tel for a.
            if ($attr === 'src' && !preg_match('~^(https?:)?//|^/|^[a-z0-9_./-]~i', $decoded)) return ' src=""';
            return ' ' . $attr . '="' . htmlspecialchars($decoded, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
        }, $html) ?? $html;
        // remove javascript in any remaining attributes crudely.
        $html = preg_replace('/(href|src)\s*=\s*("([^"]*)"|\'([^\']*)\')\s*/i', '$1=$2 ', $html) ?? $html; // noop safeguard
        $html = str_replace(['javascript:', 'vbscript:', 'data:text/html', 'data:image/svg+xml'], '', $html);
        return trim($html);
    }
}
