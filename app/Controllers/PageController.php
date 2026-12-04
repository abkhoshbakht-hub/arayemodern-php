<?php
declare(strict_types=1);

namespace Araye\Controllers;

use Araye\Auth;
use Araye\HtmlSanitizer;
use Araye\PageRules;
use Araye\Repositories\PageRepository;
use Araye\Security;
use PDO;

/** Real three-language page CRUD + publish/archive. Server-side auth + CSRF + prepared statements + audit. No fake data. */
final class PageController {
    public static function handle(string $uri, string $method, PDO $db, array $session): void {
        $userId = (int)$session['user_id'];
        $repo = new PageRepository($db);

        // permission checks server-side; not just hidden buttons.
        if (!Auth::can($db, $userId, 'admin.access')) self::forbid();
        $canRead = Auth::can($db, $userId, 'content.read');
        $canWrite = Auth::can($db, $userId, 'content.write');
        $canPublish = Auth::can($db, $userId, 'content.publish');
        $canSeo = Auth::can($db, $userId, 'seo.manage') || $canWrite;

        $base = '/admin/pages';
        $rest = trim(substr($uri, strlen($base)), '/');

        // GET list
        if ($rest === '' && $method === 'GET') {
            if (!$canRead) self::forbid();
            $q = trim((string)($_GET['q'] ?? '')); $lang = (string)($_GET['lang'] ?? ''); $status = (string)($_GET['status'] ?? '');
            $page = max(1, (int)($_GET['page'] ?? 1));
            if ($lang !== '' && !PageRules::isValidLang($lang)) self::badRequest('زبان نامعتبر است.');
            if ($status !== '' && !PageRules::isValidStatus($status)) self::badRequest('وضعیت نامعتبر است.');
            try { $data = $repo->list($q, $lang, $status, $page, 20); }
            catch (\InvalidArgumentException $e) { self::badRequest('فیلتر نامعتبر است.'); }
            self::renderList($data, $q, $lang, $status, $canWrite);
            return;
        }

        // GET create
        if ($rest === 'create' && $method === 'GET') { if (!$canWrite) self::forbid(); self::renderForm(null, $canPublish, $canSeo); return; }

        // POST create
        if ($rest === 'create' && $method === 'POST') {
            if (!$canWrite) self::forbid(); self::guardPost();
            [$slug, $pageType, $status, $data, $media] = self::readPageInput($_POST);
            if ($status === 'published' && !$canPublish) self::forbid();
            try {
                $id = $repo->create($slug, $pageType, $status, $data, $userId, $media);
                // optional translations on create; missing translation not an error.
                foreach (PageRules::LANGS as $lang) { self::maybeSaveTranslation($repo, $id, $lang, $_POST); }
                if ($status === 'published') $repo->setStatus($id, 'published', $userId);
                Auth::audit($db, $userId, 'create', 'page', (string)$id, ['slug'=>$slug,'status'=>$status], Security::clientIp());
                self::redirect('/admin/pages/' . $id . '?saved=1', 'صفحه ایجاد شد.');
            } catch (\InvalidArgumentException $e) { self::badRequest(self::errMsg($e->getMessage())); }
            catch (\PDOException $e) { self::badRequest('ذخیره نشد؛ احتمالاً نامک تکراری یا خطای دیتابیس.'); }
            return;
        }

        // routes with id
        if (preg_match('#^(\d+)(?:/(.*))?$#', $rest, $m)) {
            $id = (int)$m[1]; $sub = trim($m[2] ?? '', '/');
            $page = $repo->find($id); if (!$page) self::notFound();

            // POST translation save
            if (preg_match('#^translations/(fa|en|ar)$#', $sub, $tm) && $method === 'POST') {
                if (!$canWrite) self::forbid(); self::guardPost();
                $lang = $tm[1];
                try {
                    $repo->saveTranslation($id, $lang, self::readTranslationInput($_POST, $lang));
                    Auth::audit($db, $userId, 'translation', 'page', (string)$id, ['lang'=>$lang], Security::clientIp());
                    self::redirect('/admin/pages/' . $id . '?lang=' . $lang . '&saved=1', 'ترجمه ذخیره شد.');
                } catch (\InvalidArgumentException $e) { self::badRequest(self::errMsg($e->getMessage())); }
                catch (\PDOException $e) { self::badRequest('ترجمه ذخیره نشد؛ احتمالاً تکراری یا خطای دیتابیس.'); }
                return;
            }

            // POST status actions
            if (in_array($sub, ['publish','unpublish','archive'], true) && $method === 'POST') {
                self::guardPost();
                if ($sub === 'publish') { if (!$canPublish) self::forbid(); $repo->setStatus($id, 'published', $userId); Auth::audit($db, $userId, 'publish', 'page', (string)$id, null, Security::clientIp()); $msg='منتشر شد.'; }
                elseif ($sub === 'unpublish') { if (!$canPublish) self::forbid(); $repo->setStatus($id, 'draft', $userId); Auth::audit($db, $userId, 'unpublish', 'page', (string)$id, null, Security::clientIp()); $msg='به پیش‌نویس برگشت.'; }
                else { if (!$canPublish) self::forbid(); $repo->setStatus($id, 'archived', $userId); Auth::audit($db, $userId, 'archive', 'page', (string)$id, null, Security::clientIp()); $msg='بایگانی شد.'; }
                self::redirect('/admin/pages/' . $id . '?saved=1', $msg);
                return;
            }

            // GET edit
            if ($sub === '' && $method === 'GET') { if (!$canRead) self::forbid(); self::renderForm($page, $canPublish, $canSeo); return; }

            // POST update
            if ($sub === '' && $method === 'POST') {
                if (!$canWrite) self::forbid(); self::guardPost();
                [$slug, $pageType, $status, $data, $media] = self::readPageInput($_POST, true);
                try {
                    $repo->update($id, $slug, $pageType, $data, $userId, $media);
                    // status changes require publish permission; do not silently publish.
                    if (PageRules::isValidStatus($status) && $status !== ($page['status'] ?? 'draft')) {
                        if (!$canPublish) self::forbid();
                        $repo->setStatus($id, $status, $userId);
                    }
                    Auth::audit($db, $userId, 'update', 'page', (string)$id, ['slug'=>$slug], Security::clientIp());
                    self::redirect('/admin/pages/' . $id . '?saved=1', 'تغییرات ذخیره شد.');
                } catch (\InvalidArgumentException $e) { self::badRequest(self::errMsg($e->getMessage())); }
                catch (\PDOException $e) { self::badRequest('ذخیره نشد؛ احتمالاً نامک تکراری یا خطای دیتابیس.'); }
                return;
            }
        }

        self::notFound();
    }

    // ---------- input ----------
    /** @return array{0:string,1:string,2:string,3:array,4:array} */
    private static function readPageInput(array $in, bool $partial = false): array {
        $slug = PageRules::normalizeSlug((string)($in['slug'] ?? ''));
        $pageType = trim((string)($in['page_type'] ?? 'page')) ?: 'page';
        $status = trim((string)($in['status'] ?? 'draft')) ?: 'draft';
        if (!PageRules::isValidSlug($slug)) throw new \InvalidArgumentException('invalid_slug');
        if (!PageRules::isValidPageType($pageType)) throw new \InvalidArgumentException('invalid_page_type');
        if (!PageRules::isValidStatus($status)) throw new \InvalidArgumentException('invalid_status');
        $featuredImage = self::cleanUrl((string)($in['featured_image'] ?? ''));
        $data = ['page_type'=>$pageType, 'featured_image'=>$featuredImage];
        // preserve existing extra data where not edited is omitted in this stage; safe JSON only.
        $media = $featuredImage !== '' ? [['featured_image'=>$featuredImage]] : [];
        return [$slug, $pageType, $status, $data, $media];
    }

    /** @return array<string,mixed> */
    private static function readTranslationInput(array $in, string $lang): array {
        if (!PageRules::isValidLang($lang)) throw new \InvalidArgumentException('invalid_lang');
        return [
            'title' => trim((string)($in['title'] ?? '')),
            'short_description' => trim((string)($in['short_description'] ?? '')),
            'description' => HtmlSanitizer::clean((string)($in['description'] ?? '')), // sanitized again in repository
            'seo_title' => trim((string)($in['seo_title'] ?? '')),
            'seo_description' => trim((string)($in['seo_description'] ?? '')),
            'slug' => trim((string)($in['translation_slug'] ?? '')),
            'canonical' => self::cleanUrl((string)($in['canonical'] ?? '')),
            'og_image' => self::cleanUrl((string)($in['og_image'] ?? '')),
            'noindex' => !empty($in['noindex']),
            'meta_json' => null,
        ];
    }

    private static function maybeSaveTranslation(PageRepository $repo, int $id, string $lang, array $in): void {
        // only create translation if any field provided; missing translation not an error.
        $keys = ['title','short_description','description','seo_title','seo_description','translation_slug','canonical','og_image','noindex'];
        $any = false; foreach ($keys as $k) { if (isset($in[$lang . '_' . $k]) && trim((string)$in[$lang . '_' . $k]) !== '') { $any = true; break; } if (isset($in[$lang][$k]) && trim((string)$in[$lang][$k]) !== '') { $any = true; break; } }
        if (!$any) return;
        // support both fa_title and nested fa[title].
        $data = [];
        foreach ($keys as $k) { if (isset($in[$lang . '_' . $k])) $data[$k] = $in[$lang . '_' . $k]; }
        if (isset($in[$lang]) && is_array($in[$lang])) $data = array_merge($data, $in[$lang]);
        $repo->saveTranslation($id, $lang, self::readTranslationInput($data, $lang));
    }

    private static function guardPost(): void {
        $token = (string)($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!Security::csrfValid($token)) self::forbid('CSRF token invalid', 403);
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        if (!Security::sameOrigin($origin, $_SERVER['HTTP_HOST'] ?? null)) self::forbid('bad origin', 403);
    }

    private static function cleanUrl(string $s): string { $s=trim($s); if($s==='') return ''; if(preg_match('~^\s*(javascript|vbscript|data)\s*:~i',$s)) return ''; return mb_substr($s,0,1000); }

    // ---------- responses ----------
    private static function forbid(string $msg = 'Forbidden', int $code = 403): void { http_response_code($code); header('Content-Type: text/plain; charset=utf-8'); echo $msg; exit; }
    private static function badRequest(string $msg): void { http_response_code(400); header('Content-Type: text/html; charset=utf-8'); echo self::errPage($msg); exit; }
    private static function notFound(): void { http_response_code(404); header('Content-Type: text/html; charset=utf-8'); echo self::errPage('صفحه یافت نشد.'); exit; }
    private static function redirect(string $url, string $msg): void { header('Location: ' . $url, true, 303); exit; }

    private static function errMsg(string $code): string {
        return match($code) { 'invalid_slug'=>'نامک نامعتبر است.','invalid_lang'=>'زبان نامعتبر است.','invalid_status'=>'وضعیت نامعتبر است.','invalid_page_type'=>'نوع صفحه نامعتبر است.','slug_exists'=>'این نامک قبلاً استفاده شده.','page_not_found'=>'صفحه یافت نشد.', default=>'درخواست نامعتبر است.' };
    }

    // ---------- views (server-escaped; no innerHTML user data; no fake data) ----------
    private static function h(string $s): string { return Security::h($s); }

    /** @param array{items:array,total:int,page:int,perPage:int,pages:int} $d */
    private static function renderList(array $d, string $q, string $lang, string $status, bool $canWrite): void {
        header('Content-Type: text/html; charset=utf-8'); $h='self::h'; $csrf=Security::csrfToken();
        echo self::head('صفحات', 'rtl', 'fa');
        echo '<main class="admin-page"><header class="bar"><div><h1>مدیریت صفحات</h1><p class="muted">' . $d['total'] . ' صفحه؛ از دیتابیس واقعی. بدون داده ساختگی.</p></div>'
            . ($canWrite ? '<a class="btn primary" href="/admin/pages/create">+ ایجاد صفحه</a>' : '') . '</header>';
        // filters (GET, no POST/CSRF needed)
        echo '<form method="get" action="/admin/pages" class="card filters"><input name="q" value="' . self::h($q) . '" placeholder="جست‌وجو">'
            . '<select name="lang"><option value="">همه زبان‌ها</option>' . self::langOptions($lang) . '</select>'
            . '<select name="status"><option value="">همه وضعیت‌ها</option>' . self::statusOptions($status) . '</select>'
            . '<button class="btn" type="submit">فیلتر</button></form>';
        echo '<div class="table-wrap"><table><thead><tr><th>شناسه</th><th>عنوان</th><th>نامک</th><th>زبان</th><th>نوع</th><th>وضعیت</th><th>تکمیل ترجمه</th><th>عملیات</th></tr></thead><tbody>';
        if (!$d['items']) echo '<tr><td colspan="8" class="muted">صفحه‌ای یافت نشد.</td></tr>';
        foreach ($d['items'] as $it) {
            $title = (string)($it['title'] ?? ''); $st = (string)$it['status']; $langLabel = (string)($it['translation_lang'] ?? '-');
            echo '<tr><td>' . (int)$it['id'] . '</td><td>' . self::h($title !== '' ? $title : '(بدون عنوان)') . '</td><td>' . self::h((string)$it['slug']) . '</td>'
                . '<td>' . self::h($langLabel) . '</td><td>' . self::h(self::pageType($it)) . '</td><td>' . self::badge($st) . '</td>'
                . '<td>' . (!empty($it['is_complete']) ? 'کامل' : 'ناقص') . '</td><td><a class="btn" href="/admin/pages/' . (int)$it['id'] . '">ویرایش</a></td></tr>';
        }
        echo '</tbody></table></div>';
        // pagination
        echo '<div class="row">صفحه ' . $d['page'] . ' از ' . $d['pages'] . '</div>';
        echo '</main>' . self::foot(); exit;
    }

    private static function renderForm(?array $page, bool $canPublish, bool $canSeo): void {
        header('Content-Type: text/html; charset=utf-8');
        $isEdit = $page !== null; $id = $isEdit ? (int)$page['id'] : 0;
        $slug = $isEdit ? (string)$page['slug'] : '';
        $status = $isEdit ? (string)$page['status'] : 'draft';
        $data = $isEdit ? (json_decode((string)($page['data_json'] ?? '{}'), true) ?: []) : [];
        $pageType = (string)($data['page_type'] ?? 'page');
        $featured = (string)($data['featured_image'] ?? '');
        $translations = []; if ($isEdit) { foreach (($page['translations'] ?? []) as $t) $translations[$t['lang']] = $t; }
        $curLang = PageRules::isValidLang((string)($_GET['lang'] ?? 'fa')) ? (string)($_GET['lang'] ?? 'fa') : 'fa';
        $csrf = Security::csrfToken();
        echo self::head($isEdit ? 'ویرایش صفحه' : 'ایجاد صفحه', 'rtl', 'fa');
        echo '<main class="admin-page"><h1>' . ($isEdit ? 'ویرایش صفحه' : 'ایجاد صفحه') . '</h1>';
        if (!empty($_GET['saved'])) echo '<p class="alert ok">ذخیره شد.</p>';
        // page-level form
        $action = $isEdit ? '/admin/pages/' . $id : '/admin/pages/create';
        echo '<form method="post" action="' . $action . '" class="card" onsubmit="var b=this.querySelector(\'button[type=submit]\');if(b){b.disabled=true;}">'
            . '<input type="hidden" name="_csrf" value="' . self::h($csrf) . '">'
            . '<div class="field-grid">'
            . '<label>نامک (slug)<input name="slug" value="' . self::h($slug) . '" required pattern="[a-z0-9]+(-[a-z0-9]+)*" maxlength="190"></label>'
            . '<label>نوع صفحه<select name="page_type">' . self::typeOptions($pageType) . '</select></label>'
            . '<label>وضعیت<select name="status">' . self::statusOptions($status) . '</select>' . ($canPublish ? '' : ' <span class="muted small">(انتشار نیاز به مجوز)</span>') . '</label>'
            . '<label>تصویر شاخص (URL)<input name="featured_image" value="' . self::h($featured) . '" placeholder="/img/..."></label>'
            . '</div><button class="btn primary" type="submit">' . ($isEdit ? 'ذخیره صفحه' : 'ایجاد پیش‌نویس/صفحه') . '</button></form>';
        if (!$isEdit) { echo '</main>' . self::foot(); return; }
        // publish actions
        echo '<section class="card"><h2>انتشار و آرشیو</h2><div class="row">'
            . self::postBtn('/admin/pages/' . $id . '/publish', 'انتشار', $csrf, $canPublish)
            . self::postBtn('/admin/pages/' . $id . '/unpublish', 'بازگشت به پیش‌نویس', $csrf, $canPublish)
            . self::postBtn('/admin/pages/' . $id . '/archive', 'آرشیو', $csrf, $canPublish) . '</div></section>';
        // translations independent per language; missing translation not error. RTL fa/ar + LTR en.
        echo '<section class="card"><h2>ترجمه‌های مستقل</h2><div class="tabs">';
        foreach (PageRules::LANGS as $L) { echo '<a class="tab' . ($L===$curLang?' active':'') . '" href="/admin/pages/' . $id . '?lang=' . $L . '">' . ($L==='fa'?'فارسی':($L==='en'?'English':'العربية')) . '</a>'; }
        echo '</div>';
        $t = $translations[$curLang] ?? PageRepository::emptyTranslation($id, $curLang);
        $dir = $curLang === 'en' ? 'ltr' : 'rtl';
        echo '<form method="post" action="/admin/pages/' . $id . '/translations/' . $curLang . '" dir="' . $dir . '" lang="' . $curLang . '" class="translation-form" onsubmit="var b=this.querySelector(\'button[type=submit]\');if(b){b.disabled=true;}">'
            . '<input type="hidden" name="_csrf" value="' . self::h($csrf) . '">'
            . '<label>عنوان<input name="title" value="' . self::h((string)($t['title'] ?? '')) . '"></label>'
            . '<label>نامک ترجمه<input name="translation_slug" value="' . self::h((string)($t['slug'] ?? '')) . '" pattern="[a-z0-9]+(-[a-z0-9]+)*"></label>'
            . '<label>توضیح کوتاه<textarea name="short_description" rows="2">' . self::h((string)($t['short_description'] ?? '')) . '</textarea></label>'
            . '<label>محتوای اصلی<textarea name="description" rows="8">' . self::h((string)($t['description'] ?? '')) . '</textarea></label>'
            . '<label>عنوان SEO<input name="seo_title" value="' . self::h((string)($t['seo_title'] ?? '')) . '"></label>'
            . '<label>توضیحات SEO<textarea name="seo_description" rows="2">' . self::h((string)($t['seo_description'] ?? '')) . '</textarea></label>'
            . '<label>canonical<input name="canonical" value="' . self::h((string)($t['canonical'] ?? '')) . '"></label>'
            . '<label>تصویر Open Graph<input name="og_image" value="' . self::h((string)($t['og_image'] ?? '')) . '"></label>'
            . '<label class="inline-check"><input type="checkbox" name="noindex" value="1"' . (!empty($t['noindex']) ? ' checked' : '') . '> noindex</label>'
            . '<button class="btn primary" type="submit">ذخیره ترجمه</button></form></section>';
        echo '</main>' . self::foot(); return;
    }

    private static function postBtn(string $action, string $label, string $csrf, bool $allowed): string {
        return '<form method="post" action="' . self::h($action) . '" class="inline" onsubmit="var b=this.querySelector(\'button\');if(b){b.disabled=true;}"><input type="hidden" name="_csrf" value="' . self::h($csrf) . '"><button class="btn" type="submit"' . ($allowed ? '' : ' disabled') . '>' . self::h($label) . '</button></form>';
    }

    private static function langOptions(string $cur): string { $o=''; foreach (PageRules::LANGS as $L) { $o.='<option value="' . $L . '"' . ($L===$cur?' selected':'') . '>' . $L . '</option>'; } return $o; }
    private static function statusOptions(string $cur): string { $o=''; foreach (PageRules::STATUSES as $S) { $o.='<option value="' . $S . '"' . ($S===$cur?' selected':'') . '>' . $S . '</option>'; } return $o; }
    private static function typeOptions(string $cur): string { $o=''; foreach (PageRules::PAGE_TYPES as $T) { $o.='<option value="' . $T . '"' . ($T===$cur?' selected':'') . '>' . self::h($T) . '</option>'; } return $o; }
    private static function pageType(array $it): string { $d=json_decode((string)($it['data_json'] ?? '{}'),true) ?: []; return (string)($d['page_type'] ?? 'page'); }
    private static function badge(string $s): string { return '<span class="badge ' . self::h($s) . '">' . self::h($s) . '</span>'; }
    private static function errPage(string $msg): string { return self::head('خطا','rtl','fa') . '<main class="admin-page"><p class="alert err">' . self::h($msg) . '</p><a href="/admin/pages">بازگشت</a></main>' . self::foot(); }
    private static function head(string $title, string $dir, string $lang): string { return '<!DOCTYPE html><html lang="' . $lang . '" dir="' . $dir . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . self::h($title) . '</title>' . self::css() . '</head><body>'; }
    private static function foot(): string { return '</body></html>'; }
    private static function css(): string { return '<style>*{box-sizing:border-box}body{margin:0;background:#f5f6f8;color:#0f172a;font-family:Tahoma,system-ui,sans-serif;line-height:1.7}.admin-page{padding:24px;max-width:1200px;margin:auto}.card{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:18px;margin:14px 0}.bar{display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}h1{margin:.2rem 0}.muted{color:#64748b}.small{font-size:.85rem}.btn{border:1px solid #e2e8f0;background:#fff;border-radius:10px;padding:8px 12px;cursor:pointer;text-decoration:none;color:#0f172a;font-weight:700}.btn.primary{background:#0f3b3e;color:#fff;border-color:#0f3b3e}.btn[disabled]{opacity:.5;cursor:not-allowed}input,select,textarea{width:100%;padding:9px 11px;border:1px solid #e2e8f0;border-radius:10px;font:inherit;margin-top:4px}label{display:block;margin:10px 0;font-weight:600}.field-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}.filters{display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:8px;align-items:end}.table-wrap{overflow:auto;background:#fff;border:1px solid #e2e8f0;border-radius:12px}table{width:100%;border-collapse:collapse;font-size:.92rem}th,td{text-align:start;padding:8px 10px;border-bottom:1px solid #e2e8f0;vertical-align:top}th{color:#64748b}.alert{padding:10px 12px;border-radius:10px}.alert.err{background:#fef3f2;color:#b42318}.alert.ok{background:#ecfdf3;color:#067647}.row{display:flex;gap:8px;flex-wrap:wrap;margin:10px 0}.inline{margin:0;display:inline}.tabs{display:flex;gap:6px;margin:10px 0}.tab{padding:6px 12px;border:1px solid #e2e8f0;border-radius:999px;text-decoration:none;color:#0f172a}.tab.active{background:#0f3b3e;color:#fff}.inline-check{display:flex;gap:8px;align-items:center}.inline-check input{width:auto}.badge{display:inline-block;padding:2px 8px;border-radius:999px;border:1px solid #e2e8f0;font-size:.8rem}@media(max-width:700px){.admin-page{padding:12px}.field-grid,.filters{grid-template-columns:1fr}}</style>'; }
}
