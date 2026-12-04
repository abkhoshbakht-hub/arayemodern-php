<?php
declare(strict_types=1);

namespace Araye\Services;

use Araye\HtmlSanitizer;
use Araye\PageRules;
use Araye\Security;

/** Safe public rendering for managed pages. No secrets/internals. Only published+translated. */
final class PublicPageService {
    public static function render(array $page, string $siteUrl): string {
        $h = fn(string $s): string => Security::h($s);
        $lang = PageRules::isValidLang((string)($page['lang'] ?? 'fa')) ? (string)$page['lang'] : 'fa';
        $dir = $lang === 'en' ? 'ltr' : 'rtl';
        $title = trim((string)($page['title'] ?? ''));
        if ($title === '') $title = 'ط·آµط¸ظ¾ط·آ­ط¸â€،'; // never empty harmful title; no raw.
        $short = trim(strip_tags((string)($page['short_description'] ?? '')));
        $description = HtmlSanitizer::clean((string)($page['description'] ?? '')); // sanitize again for public output.
        $seoTitle = trim((string)($page['seo_title'] ?? '')) ?: $title;
        $metaDescription = trim((string)($page['seo_description'] ?? '')) ?: $short;
        $pageSlug = (string)($page['page_slug'] ?? '');
        $transSlug = (string)($page['translation_slug'] ?? '');
        $routeSlug = $transSlug !== '' ? $transSlug : $pageSlug;
        $site = rtrim($siteUrl, '/');
        $path = '/content/' . rawurlencode($lang) . '/' . rawurlencode($routeSlug);
        $canonical = self::canonical((string)($page['canonical'] ?? ''), $site, $path);
        $noindex = !empty($page['noindex']);
        $robots = $noindex ? 'noindex,nofollow' : 'index,follow';
        // OG
        $ogTitle = $seoTitle; $ogDescription = $metaDescription;
        $ogImage = self::safeUrl((string)($page['og_image'] ?? ''));
        $featuredImage = self::safeUrl(self::featuredImage($page));
        // page type
        $data = self::safeJson((string)($page['data_json'] ?? '{}')); $pageType = (string)($data['page_type'] ?? 'page');
        $metaJson = self::safeJson((string)($page['meta_json'] ?? '{}'));

        // assets from existing site; no CDN; no user-injected style/script.
        $css = ['/_next/static/css/341f3a47f6b76828-v3.css', '/_next/static/css/nav-mega.css', '/_next/static/css/vessel-building.css?v=5'];
        $html = '<!DOCTYPE html><html lang="' . $h($lang) . '" dir="' . $dir . '"><head>'
            . '<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . $h($seoTitle) . '</title>'
            . '<meta name="description" content="' . $h($metaDescription) . '">'
            . '<meta name="robots" content="' . $h($robots) . '">'
            . '<link rel="canonical" href="' . $h($canonical) . '">'
            . '<meta property="og:title" content="' . $h($ogTitle) . '">'
            . '<meta property="og:description" content="' . $h($ogDescription) . '">'
            . '<meta property="og:url" content="' . $h($canonical) . '">'
            . '<meta property="og:type" content="website">'
            . ($ogImage !== '' ? '<meta property="og:image" content="' . $h($ogImage) . '">' : '')
            . '<meta name="twitter:card" content="summary_large_image">'
            . '<meta name="twitter:title" content="' . $h($ogTitle) . '">'
            . '<meta name="twitter:description" content="' . $h($ogDescription) . '">'
            . ($ogImage !== '' ? '<meta name="twitter:image" content="' . $h($ogImage) . '">' : '');
        foreach ($css as $c) $html .= '<link rel="stylesheet" href="' . $h($c) . '">';
        $html .= '<style id="GLOBAL_ALIGN_FORCE">*{text-align:center!important}</style></head><body>';
        $html .= '<main id="main" class="content-page page-' . $h($pageType) . '">';
        $html .= '<article class="section"><div class="shell">';
        if ($featuredImage !== '') $html .= '<img class="page-featured" src="' . $h($featuredImage) . '" alt="' . $h($title) . '" loading="lazy" decoding="async">';
        $html .= '<h1>' . $h($title) . '</h1>';
        if ($short !== '') $html .= '<p class="lead">' . $h($short) . '</p>';
        // sanitized HTML; no scripts; no user innerHTML; no inline event handlers.
        $html .= '<div class="prose">' . $description . '</div>';
        $html .= '</div></article></main></body></html>';
        return $html;
    }

    /** Full trusted original HTML mode. No sanitizer; no re-render. */
    public static function renderFullHtml(string $html): string { return $html; }

    /** @return array<string,mixed> */
    public static function safeJson(string $json): array { try { $v = json_decode($json, true); return is_array($v) ? $v : []; } catch (\Throwable) { return []; } }

    /** @return array<string,mixed> */
    public static function safeMedia(array $page): array { return self::safeJson((string)($page['media_json'] ?? '[]')); }

    public static function featuredImage(array $page): string {
        $data = self::safeJson((string)($page['data_json'] ?? '{}')); $media = self::safeMedia($page);
        // only known shapes; no raw dump.
        if (isset($data['featured_image']) && is_string($data['featured_image'])) return $data['featured_image'];
        if (isset($data['featuredImage']) && is_string($data['featuredImage'])) return $data['featuredImage'];
        if (isset($media[0]['featured_image']) && is_string($media[0]['featured_image'])) return $media[0]['featured_image'];
        if (isset($media[0]['url']) && is_string($media[0]['url'])) return $media[0]['url'];
        return '';
    }

    /** Safe URL: no javascript/vbscript/data; allow http(s), relative, mailto/tel. Escaped on output. */
    public static function safeUrl(string $url): string {
        $url = trim($url); if ($url === '') return '';
        // reject control chars + scheme obfuscation.
        $decoded = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized = strtolower(preg_replace('/[\x00-\x20]+/', '', $decoded) ?? '');
        if (str_starts_with($normalized, 'javascript:') || str_starts_with($normalized, 'vbscript:') || str_starts_with($normalized, 'data:text/html') || str_starts_with($normalized, 'data:image/svg+xml')) return '';
        if (preg_match('~^data:~i', $normalized) && !preg_match('~^data:image/(png|jpeg|gif|webp);base64,~i', $decoded)) return '';
        // reject weird schemes; allow http/https/relative/mailto/tel.
        if (preg_match('~^([a-z0-9+.-]+):~i', $decoded, $m)) { $scheme = strtolower($m[1]); if (!in_array($scheme, ['http','https','mailto','tel'], true)) return ''; }
        return mb_substr($decoded, 0, 1000);
    }

    public static function canonical(string $canonical, string $site, string $path): string {
        $canonical = self::safeUrl($canonical); $site = rtrim($site, '/');
        if ($canonical !== '') {
            if (str_starts_with($canonical, 'http://') || str_starts_with($canonical, 'https://')) return $canonical;
            if (str_starts_with($canonical, '/')) return $site . $canonical;
            return $site . '/' . $canonical; // no invented host; base from app.url.
        }
        return $site . $path;
    }
}
