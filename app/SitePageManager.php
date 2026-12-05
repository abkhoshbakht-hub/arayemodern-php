<?php
declare(strict_types=1);

namespace Araye;

/**
 * Safe editor for the static public HTML pages.
 * - Only existing .html files under public/ are editable (no traversal, no new files, no delete).
 * - Every write is preceded by a timestamped backup outside public/.
 * - Text edits are applied to unique source snippets only; ambiguous text is read-only.
 * - Raw/SEO edits are validated before writing.
 * - No database/schema dependency.
 */
final class SitePageManager {
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const EXCLUDED_ANCESTORS = ['script', 'style', 'noscript', 'svg', 'template', 'code', 'pre'];
    private string $publicRoot;
    private string $backupRoot;

    public function __construct(string $publicRoot, ?string $backupRoot = null) {
        $rp = realpath($publicRoot);
        if ($rp === false || !is_dir($rp)) throw new \RuntimeException('public_root_missing');
        $this->publicRoot = rtrim($rp, DIRECTORY_SEPARATOR);
        $this->backupRoot = $backupRoot ?? (dirname(__DIR__) . '/storage/backups/site-html');
    }

    public function publicRoot(): string { return $this->publicRoot; }

    /** @return array<int,array{path:string,title:string,lang:string,size:int,mtime:int}> */
    public function listPages(): array {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->publicRoot, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (!$f->isFile() || strtolower($f->getExtension()) !== 'html') continue;
            $rp = realpath($f->getPathname());
            if ($rp === false || !str_starts_with($rp, $this->publicRoot . DIRECTORY_SEPARATOR)) continue;
            $rel = str_replace('\\', '/', substr($rp, strlen($this->publicRoot) + 1));
            $html = (string)@file_get_contents($rp);
            $out[] = [
                'path' => $rel,
                'title' => self::extractTitle($html),
                'lang' => self::langOf($rel),
                'size' => (int)@filesize($rp),
                'mtime' => (int)@filemtime($rp),
            ];
        }
        usort($out, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));
        return $out;
    }

    public static function langOf(string $rel): string {
        if (preg_match('#^(fa|en|ar)(/|\.html$)#', $rel, $m)) return $m[1];
        return 'root';
    }

    public static function publicUrl(string $rel): string {
        if ($rel === 'index.html') return '/';
        if (preg_match('#^(fa|en|ar)\.html$#', $rel, $m)) return '/' . $m[1];
        return '/' . (preg_replace('#\.html$#', '', $rel) ?? $rel);
    }

    public function resolve(string $rel): string {
        $rel = str_replace('\\', '/', $rel);
        if ($rel === '' || str_contains($rel, "\0") || str_starts_with($rel, '/') || preg_match('#(^|/)\.\.(/|$)#', $rel) || !preg_match('#^[A-Za-z0-9._/-]+\.html$#i', $rel)) {
            throw new \InvalidArgumentException('invalid_path');
        }
        $candidate = $this->publicRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $rp = realpath($candidate);
        if ($rp === false || !str_starts_with($rp, $this->publicRoot . DIRECTORY_SEPARATOR) || !is_file($rp)) {
            throw new \InvalidArgumentException('not_found');
        }
        if (strtolower((string)pathinfo($rp, PATHINFO_EXTENSION)) !== 'html') throw new \InvalidArgumentException('invalid_path');
        return $rp;
    }

    public function read(string $rel): string {
        $p = $this->resolve($rel);
        if ((int)@filesize($p) > self::MAX_BYTES) throw new \RuntimeException('too_large');
        $html = @file_get_contents($p);
        if ($html === false) throw new \RuntimeException('unreadable');
        return $html;
    }

    public function hash(string $rel): string { return hash('sha256', $this->read($rel)); }

    /**
     * @return array{title:string,description:string,canonical:string,blocks:array<int,array<string,mixed>>,stats:array<string,int>}
     */
    public function parse(string $html): array {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        @$dom->loadHTML('<?xml encoding="UTF-8"?>' . $html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $xp = new \DOMXPath($dom);

        $title = '';
        foreach ($xp->query('//title') as $t) { $title = trim($t->textContent); break; }

        $description = '';
        foreach ($xp->query('//meta[@name]') as $meta) {
            if (strtolower($meta->getAttribute('name')) === 'description') { $description = trim($meta->getAttribute('content')); break; }
        }

        $canonical = '';
        foreach ($xp->query('//link[@rel]') as $link) {
            if (strtolower(trim($link->getAttribute('rel'))) === 'canonical') { $canonical = trim($link->getAttribute('href')); break; }
        }

        $blocks = [];
        foreach ($xp->query('//body//text()') as $node) {
            $trim = trim((string)$node->nodeValue);
            if (mb_strlen($trim) < 2) continue;
            if (self::insideExcluded($node)) continue;
            [$raw, $unique] = self::findRaw($html, $trim);
            $blocks[] = [
                'i' => count($blocks),
                'text' => $trim,
                'raw' => $raw,
                'unique' => $unique,
                'tag' => strtolower((string)($node->parentNode?->nodeName ?? '')),
                'context' => self::contextOf($node),
            ];
        }

        $stats = [
            'images' => $xp->query('//body//img')?->length ?? 0,
            'links' => $xp->query('//body//a[@href]')?->length ?? 0,
            'scripts' => $xp->query('//script')?->length ?? 0,
            'headings' => $xp->query('//body//*[self::h1 or self::h2 or self::h3 or self::h4]')?->length ?? 0,
        ];

        return ['title' => $title, 'description' => $description, 'canonical' => $canonical, 'blocks' => $blocks, 'stats' => $stats];
    }

    /** @param array<int|string,string> $edits block index => new text @return array{changed:int,written:bool,backup:?string} */
    public function saveText(string $rel, string $expectedHash, array $edits): array {
        $path = $this->resolve($rel);
        $html = (string)file_get_contents($path);
        if (hash('sha256', $html) !== $expectedHash) throw new \RuntimeException('file_changed');

        $blocks = $this->parse($html)['blocks'];
        $changed = 0;
        foreach ($edits as $i => $newText) {
            $i = (int)$i;
            if (!isset($blocks[$i])) throw new \InvalidArgumentException('block_missing');
            $b = $blocks[$i];
            if (!$b['unique']) throw new \InvalidArgumentException('block_ambiguous');
            $newText = trim((string)$newText);
            if ($newText === $b['text']) continue;
            if (mb_strlen($newText) > 20000) throw new \InvalidArgumentException('too_long');
            if (substr_count($html, (string)$b['raw']) !== 1) throw new \RuntimeException('block_no_longer_unique');
            $pos = strpos($html, (string)$b['raw']);
            if ($pos === false) throw new \RuntimeException('block_not_found');
            $encoded = htmlspecialchars($newText, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8');
            $html = substr_replace($html, $encoded, $pos, strlen((string)$b['raw']));
            $changed++;
        }

        if ($changed === 0) return ['changed' => 0, 'written' => false, 'backup' => null];
        $this->validateHtml($html);
        $backup = $this->backup($rel, $path);
        $this->write($path, $html);
        return ['changed' => $changed, 'written' => true, 'backup' => $backup];
    }

    /** @param array{title?:string,description?:string,canonical?:string} $fields @return array{changed:int,written:bool,backup:?string} */
    public function saveSeo(string $rel, string $expectedHash, array $fields): array {
        $path = $this->resolve($rel);
        $html = (string)file_get_contents($path);
        if (hash('sha256', $html) !== $expectedHash) throw new \RuntimeException('file_changed');

        $changed = 0;
        if (array_key_exists('title', $fields)) {
            $title = self::cleanField((string)$fields['title'], 200);
            $count = 0;
            $html = (string)preg_replace_callback('~<title\b[^>]*>.*?</title>~isu', static fn(): string => '<title>' . htmlspecialchars($title, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8') . '</title>', $html, 1, $count);
            if ($count !== 1) throw new \InvalidArgumentException('title_missing');
            $changed++;
        }
        if (array_key_exists('description', $fields)) {
            $desc = self::cleanField((string)$fields['description'], 500);
            $count = 0;
            $html = (string)preg_replace_callback('~<meta\b[^>]*\bname\s*=\s*["\']description["\'][^>]*>~iu', static fn(array $m): string => self::setAttr($m[0], 'content', htmlspecialchars($desc, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8')), $html, 1, $count);
            if ($count !== 1) throw new \InvalidArgumentException('description_missing');
            $changed++;
        }
        if (array_key_exists('canonical', $fields)) {
            $canonical = self::cleanField((string)$fields['canonical'], 1000);
            if ($canonical !== '' && !preg_match('~^(https?://|/)~i', $canonical)) throw new \InvalidArgumentException('canonical_invalid');
            $count = 0;
            $html = (string)preg_replace_callback('~<link\b[^>]*\brel\s*=\s*["\']canonical["\'][^>]*>~iu', static fn(array $m): string => self::setAttr($m[0], 'href', htmlspecialchars($canonical, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8')), $html, 1, $count);
            if ($count !== 1) throw new \InvalidArgumentException('canonical_missing');
            $changed++;
        }

        if ($changed === 0) return ['changed' => 0, 'written' => false, 'backup' => null];
        $this->validateHtml($html);
        $backup = $this->backup($rel, $path);
        $this->write($path, $html);
        return ['changed' => $changed, 'written' => true, 'backup' => $backup];
    }

    /** @return array{changed:int,written:bool,backup:?string} */
    public function saveRaw(string $rel, string $expectedHash, string $newHtml): array {
        $path = $this->resolve($rel);
        $html = (string)file_get_contents($path);
        if (hash('sha256', $html) !== $expectedHash) throw new \RuntimeException('file_changed');
        if (strlen($newHtml) > self::MAX_BYTES) throw new \InvalidArgumentException('too_large');
        if (str_contains($newHtml, "\0")) throw new \InvalidArgumentException('invalid_html');
        if (!mb_check_encoding($newHtml, 'UTF-8')) throw new \InvalidArgumentException('invalid_utf8');
        if (preg_match('~<\?(php|=)~i', $newHtml)) throw new \InvalidArgumentException('php_not_allowed');
        $this->validateHtml($newHtml);
        if ($newHtml === $html) return ['changed' => 0, 'written' => false, 'backup' => null];
        $backup = $this->backup($rel, $path);
        $this->write($path, $newHtml);
        return ['changed' => 1, 'written' => true, 'backup' => $backup];
    }

    // ---------- internals ----------

    private static function extractTitle(string $html): string {
        if (preg_match('~<title\b[^>]*>(.*?)</title>~isu', $html, $m)) {
            $t = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            return mb_substr($t !== '' ? $t : 'بدون عنوان', 0, 120);
        }
        return 'بدون عنوان';
    }

    private static function insideExcluded(\DOMNode $node): bool {
        for ($p = $node->parentNode; $p instanceof \DOMElement; $p = $p->parentNode) {
            if (in_array(strtolower($p->nodeName), self::EXCLUDED_ANCESTORS, true)) return true;
            if (strtolower($p->nodeName) === 'body') break;
        }
        return false;
    }

    /** @return array{0:string,1:bool} */
    private static function findRaw(string $html, string $text): array {
        if (substr_count($html, $text) === 1) return [$text, true];
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8');
        if ($escaped !== $text && substr_count($html, $escaped) === 1) return [$escaped, true];
        $words = preg_split('/\s+/u', $text) ?: [];
        if ($words !== []) {
            $re = '~' . implode('\s+', array_map(static fn(string $w): string => preg_quote($w, '~'), $words)) . '~u';
            if (preg_match_all($re, $html, $m) === 1) return [(string)$m[0][0], true];
        }
        return [$text, false];
    }

    /** @return array{path:string,heading:string} */
    private static function contextOf(\DOMNode $node): array {
        $parts = [];
        $heading = '';
        for ($p = $node->parentNode; $p instanceof \DOMElement; $p = $p->parentNode) {
            $tag = strtolower($p->nodeName);
            if ($tag === 'body') break;
            if (in_array($tag, ['h1', 'h2', 'h3', 'h4'], true) && $heading === '') $heading = trim($p->textContent);
            if (in_array($tag, ['main', 'section', 'header', 'footer', 'nav', 'article', 'aside', 'div', 'form', 'ul', 'ol'], true)) {
                $cls = trim((string)$p->getAttribute('class'));
                $first = $cls !== '' ? '.' . explode(' ', $cls)[0] : '';
                array_unshift($parts, $tag . $first);
            }
        }
        return ['path' => implode(' › ', array_slice($parts, -4)), 'heading' => mb_substr($heading, 0, 100)];
    }

    private static function cleanField(string $v, int $max): string {
        $v = trim(preg_replace('/\s+/u', ' ', strip_tags($v)) ?? $v);
        return mb_substr($v, 0, $max);
    }

    private static function setAttr(string $tag, string $attr, string $value): string {
        $re = '~\b' . preg_quote($attr, '~') . '\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))~iu';
        if (preg_match($re, $tag)) {
            return (string)preg_replace_callback($re, static fn(): string => $attr . '="' . $value . '"', $tag, 1);
        }
        return (string)preg_replace('~\s*/?>$~', ' ' . $attr . '="' . $value . '">', $tag, 1);
    }

    private function validateHtml(string $html): void {
        if (trim($html) === '') throw new \InvalidArgumentException('invalid_html');
        if (!mb_check_encoding($html, 'UTF-8')) throw new \InvalidArgumentException('invalid_utf8');
        $lower = strtolower($html);
        if (!str_contains($lower, '<html') || !str_contains($lower, '</html') || !str_contains($lower, '<body')) {
            throw new \InvalidArgumentException('invalid_html');
        }
        $prev = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument('1.0', 'UTF-8');
            $ok = @$dom->loadHTML('<?xml encoding="UTF-8"?>' . $html, LIBXML_NONET);
            libxml_clear_errors();
            if (!$ok || $dom->getElementsByTagName('body')->length < 1) throw new \InvalidArgumentException('invalid_html');
        } finally {
            libxml_use_internal_errors($prev);
        }
    }

    private function backup(string $rel, string $path): string {
        if (!is_dir($this->backupRoot) && !mkdir($this->backupRoot, 0775, true) && !is_dir($this->backupRoot)) {
            throw new \RuntimeException('backup_failed');
        }
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', str_replace('/', '__', $rel)) ?? 'page.html';
        $file = $this->backupRoot . DIRECTORY_SEPARATOR . date('Ymd-His') . '_' . bin2hex(random_bytes(3)) . '_' . $safe;
        if (!copy($path, $file)) throw new \RuntimeException('backup_failed');
        return $file;
    }

    private function write(string $path, string $html): void {
        $tmp = $path . '.tmp-' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $html, LOCK_EX) === false) throw new \RuntimeException('write_failed');
        if (!@rename($tmp, $path)) {
            $ok = file_put_contents($path, $html, LOCK_EX) !== false;
            @unlink($tmp);
            if (!$ok) throw new \RuntimeException('write_failed');
        }
    }
}
