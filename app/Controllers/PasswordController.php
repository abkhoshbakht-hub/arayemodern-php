<?php
declare(strict_types=1);

namespace Araye\Controllers;

use Araye\AdminView;
use Araye\Auth;
use Araye\Security;
use PDO;

/**
 * Password management.
 * - /admin/password : change your own password (logged in).
 * - /admin/forgot-password : honest recovery information (no fake email).
 * No password is ever echoed, logged or stored in plain text.
 */
final class PasswordController {
    public static function handle(string $uri, string $method, PDO $db, array $session): void {
        $userId = (int)$session['user_id'];
        if (!Auth::can($db, $userId, 'admin.access')) AdminView::forbid();
        if (trim(substr($uri, strlen('/admin/password')), '/') !== '') AdminView::notFound();

        if ($method === 'GET') { self::renderForm(''); return; }
        if ($method === 'POST') { self::change($db, $session); return; }
        AdminView::notFound();
    }

    /** Public recovery page (no authentication). No email is sent; no fake success. */
    public static function forgot(): void {
        header('Content-Type: text/html; charset=utf-8');
        $h = fn(string $s): string => Security::h($s);
        echo AdminView::head('بازیابی رمز', true);
        echo '<main class="login-wrap"><section class="card login-card"><div class="brand">آرایه مدرن</div><h1>بازیابی رمز</h1>'
            . '<p class="muted">ارسال ایمیل بازیابی در این نصب تنظیم نشده، بنابراین «لینک بازیابی» جعلی نمایش داده نمی‌شود. راه‌های واقعی:</p>'
            . '<ol class="help-steps">'
            . '<li>اگر مدیر دیگری داری، او از <b>کاربران</b> می‌تواند رمز تو را عوض کند.</li>'
            . '<li>اگر دسترسی سرور/دیتابیس داری، از CLI یا phpMyAdmin رمز را بازنشانی کن (راهنما در مستندات پروژه).</li>'
            . '<li>در غیر این صورت با پشتیبانی هاست/مالک سایت تماس بگیر.</li>'
            . '</ol>'
            . '<p class="muted small">برای امنیت، هیچ رمزی از طریق این صفحه نمایش داده نمی‌شود.</p>'
            . '<p><a href="/admin/login">بازگشت به ورود</a></p></section></main>'
            . AdminView::foot();
        exit;
    }

    private static function change(PDO $db, array $session): void {
        AdminView::guardPost();
        $userId = (int)$session['user_id'];
        $current = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if (strlen($new) < 12) { self::fail('رمز جدید باید حداقل ۱۲ کاراکتر باشد.'); return; }
        if ($new !== $confirm) { self::fail('تکرار رمز جدید مطابقت ندارد.'); return; }
        if ($new === $current) { self::fail('رمز جدید باید با رمز فعلی متفاوت باشد.'); return; }

        $stmt = $db->prepare('SELECT password_hash FROM users WHERE id=? AND active=1 LIMIT 1');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        if (!$row || !Security::verifyPassword($current, (string)$row['password_hash'])) {
            self::fail('رمز فعلی نادرست است.'); return;
        }

        $db->prepare('UPDATE users SET password_hash=?, updated_at=NOW() WHERE id=?')->execute([Security::hashPassword($new), $userId]);
        // keep this session, revoke every other session of this user
        $sid = (string)($session['session_id'] ?? '');
        $db->prepare('DELETE FROM sessions WHERE user_id=? AND id<>?')->execute([$userId, $sid]);
        Auth::audit($db, $userId, 'password_change', 'user', (string)$userId, null, Security::clientIp());
        AdminView::redirect('/admin/password?saved=1');
    }

    private static function fail(string $msg): void {
        http_response_code(400);
        self::renderForm($msg);
    }

    private static function renderForm(string $error): void {
        $h = fn(string $s): string => Security::h($s);
        header('Content-Type: text/html; charset=utf-8');
        echo AdminView::head('تغییر رمز عبور');
        echo '<main><header class="bar"><div><h1>تغییر رمز عبور</h1><p class="muted">رمز فعلی را وارد کن و رمز جدید (حداقل ۱۲ کاراکتر) بگذار.</p></div></header>';
        if (!empty($_GET['saved'])) echo '<p class="alert ok">رمز تغییر کرد. نشست‌های دیگر بسته شدند.</p>';
        if ($error !== '') echo '<p class="alert err" role="alert">' . $h($error) . '</p>';
        echo '<form method="post" action="/admin/password" class="card" autocomplete="off">'
            . '<input type="hidden" name="_csrf" value="' . $h(Security::csrfToken()) . '">'
            . '<label>رمز فعلی<input type="password" name="current_password" required autocomplete="current-password"></label>'
            . '<div class="field-grid">'
            . '<label>رمز جدید<input type="password" name="new_password" required minlength="12" autocomplete="new-password"></label>'
            . '<label>تکرار رمز جدید<input type="password" name="confirm_password" required minlength="12" autocomplete="new-password"></label>'
            . '</div><button class="btn primary" type="submit">تغییر رمز</button></form>'
            . '<p class="muted small">اگر رمز را فراموش کردی: <a href="/admin/forgot-password">بازیابی رمز</a></p>'
            . '</main>' . AdminView::foot();
        exit;
    }
}
