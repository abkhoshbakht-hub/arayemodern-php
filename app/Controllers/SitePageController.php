<?php
declare(strict_types=1);

namespace Araye\Controllers;

use Araye\AdminView;
use Araye\Auth;
use Araye\Security;
use Araye\SitePageManager;
use PDO;

/**
 * Admin browser/editor for every static public HTML page.
 * Text blocks are edited without touching markup; SEO fields and raw HTML are available.
 * Every write is backed up and audited. No schema/DB writes.
 */
final class SitePageController {
    private const LANG_LABELS = ['root' => 'صفحه انتخاب زبان', 'fa' => 'فارسی (fa)', 'en' => 'English (en)', 'ar' => 'العربية (ar)'];

    public static function handle(string $uri, string $method, PDO $db, array $session): void {
        $userId = (int)$session['user_id'];
        if (!Auth::can($db, $userId, 'admin.access')) AdminView::forbid();
        $canRead = Auth::can($db, $userId, 'content.read');
        $canWrite = Auth::can($db, $userId, 'content.write');

        $rest = trim(substr($uri, strlen('/admin/site')), '/');
        $projectRoot = dirname(__DIR__, 2);
        // cPanel uses public_html as docroot; local dev uses public/.
        $publicDir = is_dir($projectRoot . '/public_html') ? $projectRoot . '/public_html' : $projectRoot . '/public';
        $manager = new SitePageManager($publicDir);

        if ($rest === '' && $method === 'GET') {
            if (!$canRead) AdminView::forbid();
            self::renderList($manager, $db);
            return;
        }

        if ($rest === 'edit' && $method === 'GET') {
            if (!$canRead) AdminView::forbid();
            self::renderEdit($manager, $db, $canWrite);
            return;
        }

        if ($rest === 'edit' && $method === 'POST') {
            if (!$canWrite) AdminView::forbid();
            AdminView::guardPost();
            self::save($manager, $db, $userId);
            return;
        }

        AdminView::notFound();
    }

    // ---------- list ----------

    private static function renderList(SitePageManager $manager, PDO $db): void {
        $h = fn(string $s): string => Security::h($s);
        $pages = $manager->listPages();
        $dbMap = self::dbPages($db);
        $groups = [];
        foreach ($pages as $p) $groups[$p['lang']][] = $p;

        header('Content-Type: text/html; charset=utf-8');
        echo AdminView::head('صفحات سایت');
        echo '<main><header class="bar"><div><h1>صفحات سایت</h1><p class="muted">' . count($pages) . ' صفحه HTML عمومی؛ از این‌جا هر صفحه را ببین و ویرایش کن.</p></div></header>';
        echo '<div class="help-note">هر ردیف یک صفحه واقعی سایت است. «ویرایش» متن‌ها، SEO و HTML همان فایل را باز می‌کند و قبل از هر ذخیره نسخه پشتیبان می‌سازد. صفحاتی که نشان <span class="badge published">CMS</span> دارند از دیتابیس هم پاسخ می‌دهند.</div>';

        foreach (['root', 'fa', 'en', 'ar'] as $lang) {
            if (empty($groups[$lang])) continue;
            echo '<section class="page-group"><h2>' . $h(self::LANG_LABELS[$lang] ?? $lang) . ' <span class="badge">' . count($groups[$lang]) . '</span></h2>';
            foreach ($groups[$lang] as $p) {
                $rel = $p['path'];
                $dbId = self::dbIdFor($rel, $dbMap);
                echo '<div class="page-row">'
                    . '<div class="page-info"><b>' . $h($p['title']) . '</b><span class="path">' . $h(SitePageManager::publicUrl($rel)) . '</span>'
                    . '<div class="page-meta"><span>' . $h($rel) . '</span><span>' . number_format($p['size'] / 1024, 1) . ' KB</span><span>' . $h(date('Y-m-d H:i', $p['mtime'])) . '</span></div></div>'
                    . '<div class="page-badges">' . ($dbId !== null ? '<span class="badge published">CMS</span>' : '<span class="badge">استاتیک</span>') . '</div>'
                    . '<div class="page-actions">'
                    . '<a class="btn" href="' . $h(SitePageManager::publicUrl($rel)) . '" target="_blank" rel="noopener">مشاهده</a>'
                    . ($dbId !== null ? '<a class="btn" href="/admin/pages/' . $dbId . '">ویرایش CMS</a>' : '')
                    . '<a class="btn primary" href="/admin/site/edit?path=' . rawurlencode($rel) . '">ویرایش</a>'
                    . '</div></div>';
            }
            echo '</section>';
        }
        echo '</main>' . AdminView::foot();
        exit;
    }

    // ---------- edit ----------

    private static function renderEdit(SitePageManager $manager, PDO $db, bool $canWrite): void {
        $h = fn(string $s): string => Security::h($s);
        $rel = (string)($_GET['path'] ?? '');
        $tab = (string)($_GET['tab'] ?? 'text');
        if (!in_array($tab, ['text', 'seo', 'raw'], true)) $tab = 'text';

        try {
            $html = $manager->read($rel);
        } catch (\InvalidArgumentException) {
            AdminView::notFound();
        } catch (\RuntimeException) {
            AdminView::badRequest('فایل قابل خواندن نیست.');
        }

        $parsed = $manager->parse($html);
        $hash = hash('sha256', $html);
        $dbId = self::dbIdFor($rel, self::dbPages($db));
        $saved = (string)($_GET['saved'] ?? '');
        $publicUrl = SitePageManager::publicUrl($rel);

        header('Content-Type: text/html; charset=utf-8');
        echo AdminView::head('ویرایش ' . $rel);
        echo '<main><header class="bar"><div><h1>' . $h($parsed['title'] !== '' ? $parsed['title'] : $rel) . '</h1>'
            . '<p class="muted"><span class="path" dir="ltr">' . $h($rel) . '</span> · ' . number_format(strlen($html) / 1024, 1) . ' KB</p></div>'
            . '<div class="row"><a class="btn" href="/admin/site">بازگشت</a><a class="btn" href="' . $h($publicUrl) . '" target="_blank" rel="noopener">مشاهده سایت</a>'
            . ($dbId !== null ? '<a class="btn" href="/admin/pages/' . $dbId . '">ویرایش CMS</a>' : '') . '</div></header>';

        if ($saved === '1') echo '<p class="alert ok">ذخیره شد و نسخه پشتیبان ساخته شد.</p>';
        elseif ($saved === '0') echo '<p class="alert ok">تغییری برای ذخیره نبود.</p>';

        if ($dbId !== null) {
            echo '<p class="help-warn">این صفحه از دیتابیس هم پاسخ می‌دهد (CMS). تغییر فایل استاتیک ممکن است در سایت دیده نشود؛ برای محتوای اصلی از <a href="/admin/pages/' . $dbId . '">ویرایش CMS</a> استفاده کن.</p>';
        }

        echo '<nav class="tabs" aria-label="حالت ویرایش">'
            . self::tabLink($rel, 'text', 'متن‌ها', $tab)
            . self::tabLink($rel, 'seo', 'SEO و عنوان', $tab)
            . self::tabLink($rel, 'raw', 'HTML خام (پیشرفته)', $tab)
            . '</nav>';

        echo '<div class="editor-layout"><div>';
        if ($tab === 'text') self::renderTextForm($rel, $hash, $parsed, $canWrite, $h);
        elseif ($tab === 'seo') self::renderSeoForm($rel, $hash, $parsed, $canWrite, $h);
        else self::renderRawForm($rel, $hash, $html, $canWrite, $h);
        echo '</div><aside class="editor-preview"><h2>پیش‌نمایش</h2><p class="muted small">نسخه ذخیره‌شده سایت؛ تغییرات ذخیره‌نشده در پیش‌نمایش دیده نمی‌شوند.</p>'
            . '<iframe src="' . $h($publicUrl) . '" title="پیش‌نمایش صفحه" loading="lazy" referrerpolicy="no-referrer"></iframe></aside></div>';
        echo '</main>' . AdminView::foot();
        exit;
    }

    private static function tabLink(string $rel, string $tab, string $label, string $current): string {
        return '<a class="tab' . ($tab === $current ? ' active' : '') . '" href="/admin/site/edit?path=' . rawurlencode($rel) . '&amp;tab=' . $tab . '">' . Security::h($label) . '</a>';
    }

    /** @param array{title:string,description:string,canonical:string,blocks:array<int,array<string,mixed>>,stats:array<string,int>} $parsed */
    private static function renderTextForm(string $rel, string $hash, array $parsed, bool $canWrite, callable $h): void {
        echo '<section class="card"><h2>ویرایش متن‌ها</h2>'
            . '<p class="muted small">هر کادر یک متن قابل مشاهده در صفحه است. تگ‌های HTML در این حالت تغییر نمی‌کنند. تصاویر: ' . (int)$parsed['stats']['images'] . ' · لینک‌ها: ' . (int)$parsed['stats']['links'] . ' · سرفصل‌ها: ' . (int)$parsed['stats']['headings'] . '</p>';
        if (!$canWrite) { echo '<p class="help-warn">شما مجوز ویرایش ندارید.</p>'; }

        echo '<form method="post" action="/admin/site/edit">'
            . '<input type="hidden" name="_csrf" value="' . $h(Security::csrfToken()) . '">'
            . '<input type="hidden" name="path" value="' . $h($rel) . '">'
            . '<input type="hidden" name="file_hash" value="' . $h($hash) . '">'
            . '<input type="hidden" name="mode" value="text">';

        $editable = 0; $ambiguous = 0;
        foreach ($parsed['blocks'] as $b) {
            $i = (int)$b['i'];
            $ctx = trim((string)$b['context']['path']);
            $heading = trim((string)$b['context']['heading']);
            $meta = ($ctx !== '' ? $ctx : 'body') . ($heading !== '' ? ' · بخش: ' . $heading : '');
            if ($b['unique']) {
                $editable++;
                echo '<section class="block"><div class="block-head"><span class="ctx">' . $h($meta) . '</span><span class="badge">&lt;' . $h((string)$b['tag']) . '&gt;</span></div>'
                    . '<textarea name="blocks[' . $i . ']" rows="2" maxlength="20000">' . $h((string)$b['text']) . '</textarea></section>';
            } else {
                $ambiguous++;
                echo '<section class="block is-ro"><div class="block-head"><span class="ctx">' . $h($meta) . '</span><span class="badge">تکراری</span></div>'
                    . '<div class="pre">' . $h((string)$b['text']) . '</div><p class="muted small">این متن چند بار در صفحه تکرار شده و برای ویرایش امن در حالت متن قابل تغییر نیست؛ از HTML خام استفاده کن.</p></section>';
            }
        }
        echo '<p class="muted small">' . $editable . ' متن قابل ویرایش · ' . $ambiguous . ' متن تکراری (فقط خواندنی)</p>';
        if ($canWrite) echo '<button class="btn primary" type="submit">ذخیره متن‌ها</button>';
        echo '</form></section>';
    }

    /** @param array{title:string,description:string,canonical:string,blocks:array<int,array<string,mixed>>,stats:array<string,int>} $parsed */
    private static function renderSeoForm(string $rel, string $hash, array $parsed, bool $canWrite, callable $h): void {
        echo '<section class="card"><h2>عنوان و SEO</h2><form method="post" action="/admin/site/edit">'
            . '<input type="hidden" name="_csrf" value="' . $h(Security::csrfToken()) . '">'
            . '<input type="hidden" name="path" value="' . $h($rel) . '">'
            . '<input type="hidden" name="file_hash" value="' . $h($hash) . '">'
            . '<input type="hidden" name="mode" value="seo">'
            . '<label>عنوان صفحه (title)<input name="seo_title" maxlength="200" value="' . $h($parsed['title']) . '"></label>'
            . '<label>توضیحات (meta description)<textarea name="seo_description" rows="3" maxlength="500">' . $h($parsed['description']) . '</textarea></label>'
            . '<label>canonical<input name="seo_canonical" dir="ltr" maxlength="1000" value="' . $h($parsed['canonical']) . '"></label>';
        if ($canWrite) echo '<button class="btn primary" type="submit">ذخیره SEO</button>';
        else echo '<p class="help-warn">شما مجوز ویرایش ندارید.</p>';
        echo '</form></section>';
    }

    private static function renderRawForm(string $rel, string $hash, string $html, bool $canWrite, callable $h): void {
        echo '<section class="card"><h2>HTML خام</h2>'
            . '<p class="help-warn">برای ویرایش ساختار، کلاس‌ها، لینک‌ها و اسکریپت‌ها. تغییر اشتباه می‌تواند ظاهر صفحه را خراب کند؛ قبل از ذخیره خودکار پشتیبان گرفته می‌شود.</p>'
            . '<form method="post" action="/admin/site/edit">'
            . '<input type="hidden" name="_csrf" value="' . $h(Security::csrfToken()) . '">'
            . '<input type="hidden" name="path" value="' . $h($rel) . '">'
            . '<input type="hidden" name="file_hash" value="' . $h($hash) . '">'
            . '<input type="hidden" name="mode" value="raw">'
            . '<label>کل سند HTML<textarea name="raw_html" rows="26" dir="ltr" spellcheck="false" style="font-family:ui-monospace,Consolas,monospace;font-size:.82rem">' . $h($html) . '</textarea></label>'
            . '<label class="inline-check"><input type="checkbox" name="confirm_raw" value="1"> می‌دانم و تأیید می‌کنم.</label>';
        if ($canWrite) echo '<button class="btn primary" type="submit">ذخیره HTML</button>';
        else echo '<p class="help-warn">شما مجوز ویرایش ندارید.</p>';
        echo '</form></section>';
    }

    // ---------- save ----------

    private static function save(SitePageManager $manager, PDO $db, int $userId): void {
        $path = (string)($_POST['path'] ?? '');
        $hash = (string)($_POST['file_hash'] ?? '');
        $mode = (string)($_POST['mode'] ?? '');
        if ($hash === '' || !preg_match('/^[a-f0-9]{64}$/', $hash)) AdminView::badRequest('درخواست نامعتبر است.');

        try {
            if ($mode === 'text') {
                $edits = $_POST['blocks'] ?? [];
                if (!is_array($edits)) $edits = [];
                $res = $manager->saveText($path, $hash, $edits);
            } elseif ($mode === 'seo') {
                $res = $manager->saveSeo($path, $hash, [
                    'title' => (string)($_POST['seo_title'] ?? ''),
                    'description' => (string)($_POST['seo_description'] ?? ''),
                    'canonical' => (string)($_POST['seo_canonical'] ?? ''),
                ]);
            } elseif ($mode === 'raw') {
                if (empty($_POST['confirm_raw'])) throw new \InvalidArgumentException('confirm_required');
                $res = $manager->saveRaw($path, $hash, (string)($_POST['raw_html'] ?? ''));
            } else {
                throw new \InvalidArgumentException('invalid_mode');
            }
        } catch (\InvalidArgumentException $e) {
            AdminView::badRequest(self::message($e->getMessage()));
        } catch (\RuntimeException $e) {
            AdminView::badRequest(self::message($e->getMessage()));
        }

        Auth::audit($db, $userId, 'site_file_save', 'site_file', $path, ['mode' => $mode, 'changed' => $res['changed'], 'written' => $res['written']], Security::clientIp());
        $tab = $mode === 'seo' ? 'seo' : ($mode === 'raw' ? 'raw' : 'text');
        AdminView::redirect('/admin/site/edit?path=' . rawurlencode($path) . '&tab=' . $tab . '&saved=' . ($res['written'] ? '1' : '0'));
    }

    private static function message(string $code): string {
        return match ($code) {
            'file_changed' => 'فایل از زمان باز کردن صفحه تغییر کرده است؛ صفحه را دوباره باز کن.',
            'block_ambiguous' => 'این متن یکتا نیست و در حالت متن قابل تغییر نیست؛ از HTML خام استفاده کن.',
            'block_no_longer_unique', 'block_not_found', 'block_missing' => 'این بخش متن دیگر پیدا نشد؛ صفحه را دوباره باز کن.',
            'title_missing', 'description_missing', 'canonical_missing' => 'این بخش در فایل صفحه پیدا نشد.',
            'canonical_invalid' => 'آدرس canonical باید با http(s) یا / شروع شود.',
            'confirm_required' => 'برای ذخیره HTML خام باید تأیید کنی.',
            'php_not_allowed' => 'کد PHP در صفحات عمومی مجاز نیست.',
            'invalid_html' => 'HTML نامعتبر است؛ ذخیره نشد.',
            'invalid_utf8' => 'متن UTF-8 معتبر نیست.',
            'too_large' => 'فایل خیلی بزرگ است.',
            'invalid_path', 'not_found' => 'صفحه پیدا نشد.',
            'invalid_mode' => 'حالت ویرایش نامعتبر است.',
            'backup_failed' => 'نسخه پشتیبان ساخته نشد؛ برای ایمنی ذخیره انجام نشد.',
            'write_failed' => 'نوشتن فایل ناموفق بود.',
            'too_long' => 'متن خیلی طولانی است.',
            default => 'ذخیره نشد؛ درخواست معتبر نیست.',
        };
    }

    // ---------- db map ----------

    /** @return array<string,int> lang/slug => content id */
    private static function dbPages(PDO $db): array {
        try {
            $rows = $db->query("SELECT c.id, c.slug, tr.lang, tr.slug AS tr_slug FROM content_items c JOIN translations tr ON tr.content_id=c.id WHERE c.type='page' AND c.status='published'")->fetchAll();
        } catch (\Throwable) {
            return [];
        }
        $map = [];
        foreach ($rows as $r) {
            $slug = (string)(($r['tr_slug'] ?? '') !== '' ? $r['tr_slug'] : $r['slug']);
            $map[(string)$r['lang'] . '/' . $slug] = (int)$r['id'];
        }
        return $map;
    }

    /** @param array<string,int> $map */
    private static function dbIdFor(string $rel, array $map): ?int {
        $key = null;
        if ($rel === 'index.html') return null;
        if (preg_match('#^(fa|en|ar)\.html$#', $rel, $m)) $key = $m[1] . '/home';
        elseif (preg_match('#^(fa|en|ar)/(.+)\.html$#', $rel, $m)) $key = $m[1] . '/' . $m[2];
        return $key !== null && isset($map[$key]) ? $map[$key] : null;
    }
}
