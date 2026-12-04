<?php
declare(strict_types=1);

namespace Araye\Repositories;

use Araye\PageRules;
use PDO;

/** Real MySQL repository for content_items(type='page') + translations. No fake data. No extra tables. */
final class PageRepository {
    public function __construct(private PDO $db) {}

    public static function fromDb(PDO $db): self { return new self($db); }

    /** @return array{items:array,total:int,page:int,perPage:int,pages:int} */
    public function list(string $q = '', string $lang = '', string $status = '', int $page = 1, int $perPage = 20): array {
        $page = max(1, $page); $perPage = max(1, min(100, $perPage));
        if ($lang !== '' && !PageRules::isValidLang($lang)) throw new \InvalidArgumentException('invalid_lang');
        if ($status !== '' && !PageRules::isValidStatus($status)) throw new \InvalidArgumentException('invalid_status');

        $where = ["c.type='page'"]; $params = [];
        if ($status !== '') { $where[] = 'c.status=?'; $params[] = $status; }
        if ($q !== '') { $where[] = "(c.slug LIKE ? OR COALESCE(tr.title,'') LIKE ? OR COALESCE(tr.description,'') LIKE ?)"; $like = '%' . $q . '%'; $params[] = $like; $params[] = $like; $params[] = $like; }
        if ($lang !== '') { $where[] = 'EXISTS (SELECT 1 FROM translations lt WHERE lt.content_id=c.id AND lt.lang=?)'; $params[] = $lang; }
        $whereSql = implode(' AND ', $where);
        $joinLang = $lang !== '' ? $lang : 'fa';

        // count: one translation row per content+lang => no inflation; no fake total.
        $countSql = "SELECT COUNT(*) FROM content_items c LEFT JOIN translations tr ON tr.content_id=c.id AND tr.lang=? WHERE {$whereSql}";
        $stmt = $this->db->prepare($countSql); $stmt->execute(array_merge([$joinLang], $params)); $total = (int)$stmt->fetchColumn();

        $sql = "SELECT c.*, tr.title AS title, tr.slug AS translation_slug, tr.lang AS translation_lang, tr.is_complete, tr.seo_title
                FROM content_items c
                LEFT JOIN translations tr ON tr.content_id=c.id AND tr.lang=?
                WHERE {$whereSql}
                ORDER BY c.sort_order, c.id DESC
                LIMIT ? OFFSET ?";
        $stmt = $this->db->prepare($sql);
        $bind = array_merge([$joinLang], $params, [$perPage, ($page - 1) * $perPage]);
        $stmt->execute($bind);
        $items = $stmt->fetchAll();
        return ['items'=>$items, 'total'=>$total, 'page'=>$page, 'perPage'=>$perPage, 'pages'=>max(1, (int)ceil($total / $perPage))];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array {
        $stmt = $this->db->prepare("SELECT * FROM content_items WHERE id=? AND type='page' LIMIT 1"); $stmt->execute([$id]); $page = $stmt->fetch();
        if (!$page) return null;
        $t = $this->db->prepare('SELECT * FROM translations WHERE content_id=? ORDER BY FIELD(lang,\'fa\',\'en\',\'ar\'), lang'); $t->execute([$id]); $page['translations'] = $t->fetchAll();
        return $page;
    }

    /** Public: only type=page + status=published + matching translation. No drafts/archived. No internals output. */
    public function findPublishedByLangSlug(string $lang, string $slug): ?array {
        if (!PageRules::isValidLang($lang) || !PageRules::isValidSlug($slug)) return null;
        $sql = "SELECT
                    c.id, c.type, c.slug AS page_slug, c.status, c.sort_order, c.published_at,
                    c.data_json, c.media_json,
                    tr.id AS translation_id, tr.lang, tr.title, tr.short_description, tr.description,
                    tr.seo_title, tr.seo_description, tr.slug AS translation_slug,
                    tr.canonical, tr.og_image, tr.noindex, tr.meta_json, tr.is_complete
                FROM content_items c
                JOIN translations tr ON tr.content_id = c.id AND tr.lang = ?
                WHERE c.type='page' AND c.status='published' AND (c.slug = ? OR tr.slug = ?)
                LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$lang, $slug, $slug]);
        $row = $stmt->fetch();
        if (!$row) return null;
        // re-assert in PHP too; never rely solely on query.
        if (!PageRepository::isPublic($row)) return null;
        return $row;
    }

    /** @return array<string,mixed>|null */
    public function translation(int $contentId, string $lang): ?array {
        if (!PageRules::isValidLang($lang)) throw new \InvalidArgumentException('invalid_lang');
        $stmt = $this->db->prepare('SELECT * FROM translations WHERE content_id=? AND lang=? LIMIT 1'); $stmt->execute([$contentId, $lang]); return $stmt->fetch() ?: null;
    }

    public function hasTranslation(int $contentId, string $lang): bool { return $this->translation($contentId, $lang) !== null; }

    /** prevent duplicate translation; MySQL uq_translation_content_lang is final guard. */
    public static function translationKey(int $contentId, string $lang): string { return $contentId . '|' . $lang; }

    public function create(string $slug, string $pageType, string $status, array $data, int $userId, array $media = []): int {
        if (!PageRules::isValidSlug($slug)) throw new \InvalidArgumentException('invalid_slug');
        if (!PageRules::isValidPageType($pageType)) throw new \InvalidArgumentException('invalid_page_type');
        if (!PageRules::isValidStatus($status)) throw new \InvalidArgumentException('invalid_status');
        // no duplicate page slug; uq_content_type_slug final guard.
        $existing = $this->db->prepare("SELECT id FROM content_items WHERE type='page' AND slug=? LIMIT 1"); $existing->execute([$slug]);
        if ($existing->fetch()) throw new \InvalidArgumentException('slug_exists');

        $sql = "INSERT INTO content_items (type,slug,status,sort_order,data_json,media_json,created_by,updated_by,published_at,created_at,updated_at)
                VALUES ('page',?,?,0,?,?,?,?,?,NOW(),NOW())";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            $slug, $status, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), json_encode($media, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $userId, $userId, $status === 'published' ? date('Y-m-d H:i:s') : null,
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function update(int $id, string $slug, string $pageType, array $data, int $userId, ?array $media = null): void {
        if (!PageRules::isValidSlug($slug)) throw new \InvalidArgumentException('invalid_slug');
        if (!PageRules::isValidPageType($pageType)) throw new \InvalidArgumentException('invalid_page_type');
        // no duplicate; uq final guard.
        $existing = $this->db->prepare("SELECT id FROM content_items WHERE type='page' AND slug=? AND id<>? LIMIT 1"); $existing->execute([$slug, $id]);
        if ($existing->fetch()) throw new \InvalidArgumentException('slug_exists');

        if ($media === null) {
            $stmt = $this->db->prepare('UPDATE content_items SET slug=?, data_json=?, updated_by=?, updated_at=NOW() WHERE id=? AND type=\'page\'');
            $stmt->execute([$slug, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $userId, $id]);
        } else {
            $stmt = $this->db->prepare('UPDATE content_items SET slug=?, data_json=?, media_json=?, updated_by=?, updated_at=NOW() WHERE id=? AND type=\'page\'');
            $stmt->execute([$slug, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), json_encode($media, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $userId, $id]);
        }
    }

    /** Save independent translation; prevent duplicate; missing translation not an error. */
    public function saveTranslation(int $contentId, string $lang, array $t): void {
        if (!PageRules::isValidLang($lang)) throw new \InvalidArgumentException('invalid_lang');
        // ensure parent page exists.
        $p = $this->db->prepare("SELECT 1 FROM content_items WHERE id=? AND type='page' LIMIT 1"); $p->execute([$contentId]);
        if (!$p->fetch()) throw new \InvalidArgumentException('page_not_found');

        $translationSlug = $t['slug'] !== null && $t['slug'] !== '' ? (string)$t['slug'] : null;
        if ($translationSlug !== null && !PageRules::isValidSlug($translationSlug)) throw new \InvalidArgumentException('invalid_slug');

        $title = self::cleanText((string)($t['title'] ?? ''), 500);
        $short = self::cleanText((string)($t['short_description'] ?? ''), 2000);
        $desc = \Araye\HtmlSanitizer::clean((string)($t['description'] ?? ''));
        $seoTitle = self::cleanText((string)($t['seo_title'] ?? ''), 500);
        $seoDesc = self::cleanText((string)($t['seo_description'] ?? ''), 2000);
        $canonical = self::cleanUrl((string)($t['canonical'] ?? ''));
        $og = self::cleanUrl((string)($t['og_image'] ?? ''));
        $noindex = !empty($t['noindex']) ? 1 : 0;
        $meta = isset($t['meta_json']) ? json_encode($t['meta_json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        $complete = self::translationComplete(['title'=>$title,'description'=>$desc,'seo_title'=>$seoTitle,'seo_description'=>$seoDesc]) ? 1 : 0;

        // MySQL atomic upsert + unique key uq_translation_content_lang. no duplicate.
        $sql = 'INSERT INTO translations (content_id,lang,title,short_description,description,seo_title,seo_description,slug,canonical,og_image,noindex,meta_json,is_complete,created_at,updated_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())
                ON DUPLICATE KEY UPDATE title=VALUES(title), short_description=VALUES(short_description), description=VALUES(description),
                  seo_title=VALUES(seo_title), seo_description=VALUES(seo_description), slug=VALUES(slug), canonical=VALUES(canonical),
                  og_image=VALUES(og_image), noindex=VALUES(noindex), meta_json=VALUES(meta_json), is_complete=VALUES(is_complete), updated_at=NOW()';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$contentId, $lang, $title, $short, $desc, $seoTitle, $seoDesc, $translationSlug, $canonical, $og, $noindex, $meta, $complete]);
    }

    public function setStatus(int $id, string $status, int $userId): void {
        if (!PageRules::isValidStatus($status)) throw new \InvalidArgumentException('invalid_status');
        if ($status === 'published') {
            $stmt = $this->db->prepare("UPDATE content_items SET status='published', published_at=NOW(), updated_by=?, updated_at=NOW() WHERE id=? AND type='page'"); $stmt->execute([$userId, $id]);
        } elseif ($status === 'draft') {
            $stmt = $this->db->prepare("UPDATE content_items SET status='draft', published_at=NULL, updated_by=?, updated_at=NOW() WHERE id=? AND type='page'"); $stmt->execute([$userId, $id]);
        } else {
            $stmt = $this->db->prepare("UPDATE content_items SET status='archived', updated_by=?, updated_at=NOW() WHERE id=? AND type='page'"); $stmt->execute([$userId, $id]);
        }
    }

    /** Only published pages are publicly renderable; drafts never leak. */
    public static function isPublic(array $page): bool { return ($page['status'] ?? null) === 'published'; }

    /** Missing translation must not error; return safe empty structure. */
    public static function emptyTranslation(int $contentId, string $lang): array {
        return ['content_id'=>$contentId,'lang'=>$lang,'title'=>'','short_description'=>'','description'=>'','seo_title'=>'','seo_description'=>'','slug'=>null,'canonical'=>null,'og_image'=>null,'noindex'=>0,'meta_json'=>null,'is_complete'=>0];
    }

    public static function translationComplete(array $t): bool {
        return trim((string)($t['title'] ?? '')) !== '' && trim(strip_tags((string)($t['description'] ?? ''))) !== '';
    }

    private static function cleanText(string $s, int $max): string { return mb_substr(trim($s), 0, $max); }

    private static function cleanUrl(string $s): string {
        $s = trim($s); if ($s === '') return '';
        // disallow javascript/vbscript/data; allow http/https/relative.
        if (preg_match('~^\s*(javascript|vbscript|data)\s*:~i', $s)) return '';
        return mb_substr($s, 0, 1000);
    }
}
