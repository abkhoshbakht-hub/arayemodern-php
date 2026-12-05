<?php
declare(strict_types=1);

namespace Araye\Controllers;

use Araye\AdminView;
use Araye\Auth;
use Araye\Security;
use PDO;

/**
 * Admin menus management (existing `menus` table; no schema change).
 * Server-side RBAC + CSRF + prepared statements + audit. No destructive delete.
 */
final class MenuController {
    private const LANGS = ['all', 'fa', 'en', 'ar'];

    public static function handle(string $uri, string $method, PDO $db, array $session): void {
        $userId = (int)$session['user_id'];
        if (!Auth::can($db, $userId, 'admin.access')) AdminView::forbid();
        if (!Auth::can($db, $userId, 'menu.manage')) AdminView::forbid();

        $rest = trim(substr($uri, strlen('/admin/menus')), '/');

        if ($rest === '' && $method === 'GET') { self::renderList($db); return; }
        if ($rest === 'create' && $method === 'GET') { self::renderForm($db, null); return; }
        if ($rest === 'create' && $method === 'POST') { self::save($db, $userId, 0); return; }

        if (preg_match('#^(\d+)(?:/(toggle))?$#', $rest, $m)) {
            $id = (int)$m[1]; $sub = $m[2] ?? '';
            $menu = self::find($db, $id);
            if (!$menu) AdminView::notFound();

            if ($sub === 'toggle' && $method === 'POST') {
                AdminView::guardPost();
                $db->prepare('UPDATE menus SET hidden=IF(hidden=1,0,1), updated_at=NOW() WHERE id=?')->execute([$id]);
                Auth::audit($db, $userId, 'menu_toggle', 'menu', (string)$id, null, Security::clientIp());
                AdminView::redirect('/admin/menus?saved=1');
            }
            if ($sub === '' && $method === 'GET') { self::renderForm($db, $menu); return; }
            if ($sub === '' && $method === 'POST') { self::save($db, $userId, $id); return; }
        }

        AdminView::notFound();
    }

    private static function save(PDO $db, int $userId, int $id): void {
        AdminView::guardPost();

        $lang = (string)($_POST['lang'] ?? 'all');
        if (!in_array($lang, self::LANGS, true)) AdminView::badRequest('زبان نامعتبر است.');

        $labels = [];
        foreach (['fa', 'en', 'ar'] as $l) {
            $v = trim((string)($_POST['label_' . $l] ?? ''));
            if ($v !== '') $labels[$l] = mb_substr($v, 0, 200);
        }
        if (!$labels) AdminView::badRequest('حداقل یک برچسب لازم است.');

        $url = trim((string)($_POST['url'] ?? ''));
        if ($url === '' || mb_strlen($url) > 1000) AdminView::badRequest('آدرس نامعتبر است.');
        if (preg_match('~^\s*(javascript|vbscript|data)\s*:~i', $url)) AdminView::badRequest('آدرس نامعتبر است.');

        $parentId = isset($_POST['parent_id']) && (string)$_POST['parent_id'] !== '' ? (int)$_POST['parent_id'] : null;
        if ($parentId !== null) {
            if ($parentId === $id) AdminView::badRequest('والد نمی‌تواند خودش باشد.');
            if (!self::find($db, $parentId)) AdminView::badRequest('منوی والد یافت نشد.');
            if ($id > 0 && self::isDescendant($db, $parentId, $id)) AdminView::badRequest('ساختار حلقه‌ای مجاز نیست.');
        }

        $sort = max(0, min(100000, (int)($_POST['sort_order'] ?? 0)));
        $hidden = !empty($_POST['hidden']) ? 1 : 0;
        $external = !empty($_POST['external']) ? 1 : 0;
        $labelJson = json_encode($labels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($id > 0) {
            $db->prepare('UPDATE menus SET lang=?, label_json=?, url=?, parent_id=?, sort_order=?, hidden=?, external=?, updated_at=NOW() WHERE id=?')
                ->execute([$lang, $labelJson, $url, $parentId, $sort, $hidden, $external, $id]);
            Auth::audit($db, $userId, 'menu_update', 'menu', (string)$id, ['url' => $url, 'lang' => $lang], Security::clientIp());
        } else {
            $db->prepare('INSERT INTO menus (lang,label_json,url,parent_id,sort_order,hidden,external,created_at,updated_at) VALUES (?,?,?,?,?,?,?,NOW(),NOW())')
                ->execute([$lang, $labelJson, $url, $parentId, $sort, $hidden, $external]);
            $id = (int)$db->lastInsertId();
            Auth::audit($db, $userId, 'menu_create', 'menu', (string)$id, ['url' => $url, 'lang' => $lang], Security::clientIp());
        }

        AdminView::redirect('/admin/menus?saved=1');
    }

    private static function isDescendant(PDO $db, int $candidateParent, int $id): bool {
        $cur = $candidateParent; $guard = 0;
        while ($cur !== null && $guard++ < 100) {
            if ($cur === $id) return true;
            $s = $db->prepare('SELECT parent_id FROM menus WHERE id=?');
            $s->execute([$cur]);
            $v = $s->fetchColumn();
            $cur = ($v === false || $v === null) ? null : (int)$v;
        }
        return false;
    }

    /** @return array<string,mixed>|null */
    private static function find(PDO $db, int $id): ?array {
        $s = $db->prepare('SELECT * FROM menus WHERE id=? LIMIT 1');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    /** @return array<string,string> */
    private static function labels(array|string|null $raw): array {
        if (is_string($raw)) $raw = json_decode($raw, true);
        return is_array($raw) ? array_map('strval', $raw) : [];
    }

    private static function renderList(PDO $db): void {
        $h = fn(string $s): string => Security::h($s);
        $menus = $db->query('SELECT * FROM menus ORDER BY lang, sort_order, id')->fetchAll();
        $byId = [];
        foreach ($menus as $m) $byId[(int)$m['id']] = $m;
        header('Content-Type: text/html; charset=utf-8');
        echo AdminView::head('منوها');
        echo '<main><header class="bar"><div><h1>مدیریت منوها</h1><p class="muted">' . count($menus) . ' آیتم؛ داده واقعی.</p></div><a class="btn primary" href="/admin/menus/create">+ آیتم جدید</a></header>';
        if (!empty($_GET['saved'])) echo '<p class="alert ok">ذخیره شد.</p>';
        echo '<div class="table-wrap"><table><thead><tr><th>شناسه</th><th>برچسب</th><th>آدرس</th><th>زبان</th><th>والد</th><th>ترتیب</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>';
        if (!$menus) echo '<tr><td colspan="8" class="muted">منویی ثبت نشده.</td></tr>';
        foreach ($menus as $m) {
            $id = (int)$m['id']; $labels = self::labels($m['label_json'] ?? null);
            $label = $labels['fa'] ?? ($labels['en'] ?? ($labels['ar'] ?? '-'));
            $parent = $m['parent_id'] !== null && isset($byId[(int)$m['parent_id']]) ? (string)(self::labels($byId[(int)$m['parent_id']]['label_json'] ?? null)['fa'] ?? $byId[(int)$m['parent_id']]['url']) : '-';
            echo '<tr><td>' . $id . '</td><td>' . $h($label) . '</td><td>' . $h((string)$m['url']) . '</td><td>' . $h((string)$m['lang']) . '</td>'
                . '<td>' . $h($parent) . '</td><td>' . (int)$m['sort_order'] . '</td>'
                . '<td><span class="badge ' . (!empty($m['hidden']) ? 'archived' : 'published') . '">' . (!empty($m['hidden']) ? 'مخفی' : 'نمایش') . '</span>' . (!empty($m['external']) ? ' <span class="badge">خارجی</span>' : '') . '</td>'
                . '<td><a class="btn" href="/admin/menus/' . $id . '">ویرایش</a> '
                . '<form method="post" action="/admin/menus/' . $id . '/toggle" class="inline"><input type="hidden" name="_csrf" value="' . $h(Security::csrfToken()) . '"><button class="btn" type="submit">' . (!empty($m['hidden']) ? 'نمایش' : 'مخفی') . '</button></form></td></tr>';
        }
        echo '</tbody></table></div></main>' . AdminView::foot();
        exit;
    }

    /** @param array<string,mixed>|null $menu */
    private static function renderForm(PDO $db, ?array $menu): void {
        $h = fn(string $s): string => Security::h($s);
        $isEdit = $menu !== null; $id = $isEdit ? (int)$menu['id'] : 0;
        $labels = $isEdit ? self::labels($menu['label_json'] ?? null) : [];
        $lang = $isEdit ? (string)$menu['lang'] : 'all';
        $url = $isEdit ? (string)$menu['url'] : '';
        $parentId = $isEdit && $menu['parent_id'] !== null ? (int)$menu['parent_id'] : 0;
        $sort = $isEdit ? (int)$menu['sort_order'] : 0;
        $hidden = $isEdit ? !empty($menu['hidden']) : false;
        $external = $isEdit ? !empty($menu['external']) : false;

        $parents = $db->query('SELECT id,url,label_json FROM menus ORDER BY sort_order, id')->fetchAll();
        $options = '<option value="">بدون والد</option>';
        foreach ($parents as $p) {
            $pid = (int)$p['id'];
            if ($pid === $id) continue;
            $pl = self::labels($p['label_json'] ?? null);
            $options .= '<option value="' . $pid . '"' . ($pid === $parentId ? ' selected' : '') . '>' . $h(($pl['fa'] ?? $p['url']) . ' (#' . $pid . ')') . '</option>';
        }

        header('Content-Type: text/html; charset=utf-8');
        echo AdminView::head($isEdit ? 'ویرایش منو' : 'منوی جدید');
        echo '<main><header class="bar"><div><h1>' . ($isEdit ? 'ویرایش منو' : 'منوی جدید') . '</h1></div><a class="btn" href="/admin/menus">بازگشت</a></header>'
            . '<form method="post" action="' . ($isEdit ? '/admin/menus/' . $id : '/admin/menus/create') . '" class="card">'
            . '<input type="hidden" name="_csrf" value="' . $h(Security::csrfToken()) . '">'
            . '<div class="field-grid">'
            . '<label>زبان<select name="lang">' . self::langOptions($lang) . '</select></label>'
            . '<label>آدرس (URL)<input name="url" value="' . $h($url) . '" required maxlength="1000" placeholder="/fa/services"></label>'
            . '<label>برچسب فارسی<input name="label_fa" value="' . $h($labels['fa'] ?? '') . '" maxlength="200"></label>'
            . '<label>برچسب انگلیسی<input name="label_en" value="' . $h($labels['en'] ?? '') . '" maxlength="200"></label>'
            . '<label>برچسب عربی<input name="label_ar" value="' . $h($labels['ar'] ?? '') . '" maxlength="200"></label>'
            . '<label>والد<select name="parent_id">' . $options . '</select></label>'
            . '<label>ترتیب<input name="sort_order" type="number" min="0" max="100000" value="' . $sort . '"></label>'
            . '</div>'
            . '<label class="inline"><input type="checkbox" name="hidden" value="1"' . ($hidden ? ' checked' : '') . '> مخفی</label> '
            . '<label class="inline"><input type="checkbox" name="external" value="1"' . ($external ? ' checked' : '') . '> لینک خارجی</label>'
            . '<div class="row"><button class="btn primary" type="submit">ذخیره</button></div></form></main>' . AdminView::foot();
        exit;
    }

    private static function langOptions(string $cur): string {
        $o = '';
        foreach (self::LANGS as $l) $o .= '<option value="' . $l . '"' . ($l === $cur ? ' selected' : '') . '>' . $l . '</option>';
        return $o;
    }
}
