<?php
declare(strict_types=1);

namespace Araye\Controllers;

use Araye\AdminView;
use Araye\Auth;
use Araye\Security;
use PDO;

/**
 * Admin settings management (existing `settings` table; no schema change).
 * Values are JSON; invalid JSON is rejected. RBAC + CSRF + audit.
 */
final class SettingsController {
    public static function handle(string $uri, string $method, PDO $db, array $session): void {
        $userId = (int)$session['user_id'];
        if (!Auth::can($db, $userId, 'admin.access')) AdminView::forbid();
        if (!Auth::can($db, $userId, 'settings.manage')) AdminView::forbid();

        $rest = trim(substr($uri, strlen('/admin/settings')), '/');
        if ($rest !== '') AdminView::notFound();

        if ($method === 'GET') { self::renderList($db); return; }

        if ($method === 'POST') {
            AdminView::guardPost();
            $key = trim((string)($_POST['key'] ?? ''));
            $raw = (string)($_POST['value_json'] ?? '');
            if ($key === '' || mb_strlen($key) > 190) AdminView::badRequest('کلید نامعتبر است.');
            if (strlen($raw) > 100000) AdminView::badRequest('مقدار طولانی است.');
            json_decode($raw, true);
            if (json_last_error() !== JSON_ERROR_NONE) AdminView::badRequest('JSON نامعتبر است.');

            $chk = $db->prepare('SELECT 1 FROM settings WHERE `key`=? LIMIT 1');
            $chk->execute([$key]);
            if (!$chk->fetch()) AdminView::notFound();

            $db->prepare('UPDATE settings SET value_json=?, updated_at=NOW() WHERE `key`=?')->execute([$raw, $key]);
            Auth::audit($db, $userId, 'setting_update', 'setting', $key, null, Security::clientIp());
            AdminView::redirect('/admin/settings?saved=1');
        }

        AdminView::notFound();
    }

    private static function renderList(PDO $db): void {
        $h = fn(string $s): string => Security::h($s);
        $rows = $db->query('SELECT `key`, value_json, updated_at FROM settings ORDER BY `key`')->fetchAll();
        header('Content-Type: text/html; charset=utf-8');
        echo AdminView::head('تنظیمات');
        echo '<main><header class="bar"><div><h1>تنظیمات سایت</h1><p class="muted">مقادیر JSON؛ همان کلیدهای موجود دیتابیس.</p></div></header>';
        if (!empty($_GET['saved'])) echo '<p class="alert ok">ذخیره شد.</p>';
        if (!$rows) echo '<p class="muted">تنظیمی ثبت نشده.</p>';
        foreach ($rows as $r) {
            $key = (string)$r['key'];
            $val = (string)($r['value_json'] ?? '');
            echo '<section class="card"><h2>' . $h($key) . '</h2><p class="muted small">آخرین تغییر: ' . $h((string)$r['updated_at']) . '</p>'
                . '<form method="post" action="/admin/settings">'
                . '<input type="hidden" name="_csrf" value="' . $h(Security::csrfToken()) . '">'
                . '<input type="hidden" name="key" value="' . $h($key) . '">'
                . '<label>مقدار JSON<textarea name="value_json" rows="3" dir="ltr" spellcheck="false">' . $h($val) . '</textarea></label>'
                . '<button class="btn primary" type="submit">ذخیره</button></form></section>';
        }
        echo '</main>' . AdminView::foot();
        exit;
    }
}
