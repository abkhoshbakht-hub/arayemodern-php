<?php
declare(strict_types=1);

namespace Araye\Controllers;

use Araye\AdminView;
use Araye\Auth;
use Araye\Security;
use PDO;

/**
 * Admin users management. No default user, no fake data.
 * Passwords are hashed; never displayed or logged. RBAC + CSRF + audit on every write.
 */
final class UserController {
    private const ROLES = ['super_admin', 'content_manager', 'editor'];

    public static function handle(string $uri, string $method, PDO $db, array $session): void {
        $userId = (int)$session['user_id'];
        if (!Auth::can($db, $userId, 'admin.access')) AdminView::forbid();
        if (!Auth::can($db, $userId, 'users.manage')) AdminView::forbid();

        $rest = trim(substr($uri, strlen('/admin/users')), '/');

        if ($rest === '' && $method === 'GET') { self::renderList($db, $userId); return; }
        if ($rest === 'create' && $method === 'GET') { self::renderCreate(); return; }
        if ($rest === 'create' && $method === 'POST') { self::doCreate($db, $userId); return; }

        if (preg_match('#^(\d+)/password$#', $rest, $m)) {
            $id = (int)$m[1];
            $target = self::findUser($db, $id);
            if (!$target) AdminView::notFound();
            if ($id === $userId) AdminView::forbid('For your own password use /admin/password.');
            if ($method === 'GET') { self::renderPassword($target); return; }
            if ($method === 'POST') { self::doResetPassword($db, $userId, $target); return; }
        }

        if (preg_match('#^(\d+)/(role|active|revoke)$#', $rest, $m) && $method === 'POST') {
            $id = (int)$m[1]; $action = $m[2];
            AdminView::guardPost();
            $target = self::findUser($db, $id);
            if (!$target) AdminView::notFound();
            if ($id === $userId) AdminView::forbid('You cannot modify your own account here.');

            if ($action === 'role') {
                $role = (string)($_POST['role'] ?? '');
                if (!in_array($role, self::ROLES, true)) AdminView::badRequest('نقش نامعتبر است.');
                $db->prepare('DELETE FROM user_roles WHERE user_id=?')->execute([$id]);
                $stmt = $db->prepare('INSERT INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE slug=? LIMIT 1');
                $stmt->execute([$id, $role]);
                Auth::audit($db, $userId, 'user_role', 'user', (string)$id, ['role' => $role], Security::clientIp());
                AdminView::redirect('/admin/users?saved=1');
            }

            if ($action === 'active') {
                $active = !empty($_POST['active']) ? 1 : 0;
                $db->prepare('UPDATE users SET active=? WHERE id=?')->execute([$active, $id]);
                if ($active === 0) Auth::revokeAll($db, $id);
                Auth::audit($db, $userId, $active ? 'user_activate' : 'user_deactivate', 'user', (string)$id, null, Security::clientIp());
                AdminView::redirect('/admin/users?saved=1');
            }

            if ($action === 'revoke') {
                Auth::revokeAll($db, $id);
                Auth::audit($db, $userId, 'user_revoke_sessions', 'user', (string)$id, null, Security::clientIp());
                AdminView::redirect('/admin/users?saved=1');
            }
        }

        AdminView::notFound();
    }

    private static function doCreate(PDO $db, int $userId): void {
        AdminView::guardPost();
        $username = strtolower(trim((string)($_POST['username'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $role = (string)($_POST['role'] ?? 'editor');

        if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,99}$/', $username)) AdminView::badRequest('نام کاربری نامعتبر است (۳ تا ۱۰۰ کاراکتر لاتین/عدد/نقطه/خط تیره).');
        if ($name === '' || mb_strlen($name) > 160) AdminView::badRequest('نام الزامی و حداکثر ۱۶۰ کاراکتر است.');
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190)) AdminView::badRequest('ایمیل نامعتبر است.');
        if (strlen($password) < 12) AdminView::badRequest('رمز عبور باید حداقل ۱۲ کاراکتر باشد.');
        if (!in_array($role, self::ROLES, true)) AdminView::badRequest('نقش نامعتبر است.');

        $chk = $db->prepare('SELECT id FROM users WHERE username=? LIMIT 1');
        $chk->execute([$username]);
        if ($chk->fetch()) AdminView::badRequest('این نام کاربری قبلاً ثبت شده است.');
        if ($email !== '') {
            $chk = $db->prepare('SELECT id FROM users WHERE email=? LIMIT 1');
            $chk->execute([$email]);
            if ($chk->fetch()) AdminView::badRequest('این ایمیل قبلاً ثبت شده است.');
        }

        $db->beginTransaction();
        try {
            $db->prepare('INSERT INTO users (username,name,email,password_hash,active,created_at,updated_at) VALUES (?,?,?,?,1,NOW(),NOW())')
                ->execute([$username, $name, $email !== '' ? $email : null, Security::hashPassword($password)]);
            $id = (int)$db->lastInsertId();
            $db->prepare('INSERT INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE slug=? LIMIT 1')->execute([$id, $role]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        Auth::audit($db, $userId, 'user_create', 'user', (string)$id, ['username' => $username, 'role' => $role], Security::clientIp());
        AdminView::redirect('/admin/users?saved=1');
    }

    /** @return array<string,mixed>|null */
    private static function findUser(PDO $db, int $id): ?array {
        $stmt = $db->prepare('SELECT id,username,name,email,active FROM users WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /** @param array<string,mixed> $target */
    private static function renderPassword(array $target): void {
        $h = fn(string $s): string => Security::h($s);
        $id = (int)$target['id'];
        header('Content-Type: text/html; charset=utf-8');
        echo AdminView::head('تعیین رمز جدید');
        echo '<main><header class="bar"><div><h1>تعیین رمز جدید برای ' . $h((string)$target['username']) . '</h1>'
            . '<p class="muted">رمز فعلی نمایش داده نمی‌شود؛ رمز جدید را تو تعیین می‌کنی. همه نشست‌های این کاربر بسته می‌شوند.</p></div>'
            . '<a class="btn" href="/admin/users">بازگشت</a></header>'
            . '<form method="post" action="/admin/users/' . $id . '/password" class="card" autocomplete="off">'
            . '<input type="hidden" name="_csrf" value="' . $h(Security::csrfToken()) . '">'
            . '<div class="field-grid">'
            . '<label>رمز جدید<input type="password" name="new_password" required minlength="12" autocomplete="new-password"></label>'
            . '<label>تکرار رمز<input type="password" name="confirm_password" required minlength="12" autocomplete="new-password"></label>'
            . '</div><button class="btn primary" type="submit">ذخیره رمز</button></form></main>' . AdminView::foot();
        exit;
    }

    /** @param array<string,mixed> $target */
    private static function doResetPassword(PDO $db, int $userId, array $target): void {
        AdminView::guardPost();
        $id = (int)$target['id'];
        $new = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        if (strlen($new) < 12) AdminView::badRequest('رمز جدید باید حداقل ۱۲ کاراکتر باشد.');
        if ($new !== $confirm) AdminView::badRequest('تکرار رمز مطابقت ندارد.');
        $db->prepare('UPDATE users SET password_hash=?, updated_at=NOW() WHERE id=?')->execute([Security::hashPassword($new), $id]);
        Auth::revokeAll($db, $id);
        Auth::audit($db, $userId, 'user_password_reset', 'user', (string)$id, null, Security::clientIp());
        AdminView::redirect('/admin/users?password_reset=1');
    }

    private static function renderList(PDO $db, int $currentUserId): void {
        $h = fn(string $s): string => Security::h($s);
        $users = $db->query('SELECT u.id,u.username,u.name,u.email,u.active,u.last_login_at,u.created_at,
                (SELECT GROUP_CONCAT(r.slug ORDER BY r.slug) FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id) AS roles
            FROM users u ORDER BY u.id')->fetchAll();
        header('Content-Type: text/html; charset=utf-8');
        echo AdminView::head('کاربران');
        echo '<main><header class="bar"><div><h1>مدیریت کاربران</h1><p class="muted">' . count($users) . ' کاربر؛ بدون حساب پیش‌فرض.</p></div><a class="btn primary" href="/admin/users/create">+ کاربر جدید</a></header>';
        if (!empty($_GET['saved'])) echo '<p class="alert ok">ذخیره شد.</p>';
        if (!empty($_GET['password_reset'])) echo '<p class="alert ok">رمز کاربر عوض شد و نشست‌هایش بسته شد.</p>';
        echo '<div class="table-wrap"><table><thead><tr><th>شناسه</th><th>نام کاربری</th><th>نام</th><th>ایمیل</th><th>نقش‌ها</th><th>وضعیت</th><th>آخرین ورود</th><th>عملیات</th></tr></thead><tbody>';
        if (!$users) echo '<tr><td colspan="8" class="muted">کاربری ثبت نشده. اولین کاربر را از «کاربر جدید» یا CLI بسازید.</td></tr>';
        foreach ($users as $u) {
            $id = (int)$u['id'];
            $roles = (string)($u['roles'] ?? '');
            $self = $id === $currentUserId;
            echo '<tr><td>' . $id . '</td><td>' . $h((string)$u['username']) . '</td><td>' . $h((string)$u['name']) . '</td>'
                . '<td>' . $h((string)($u['email'] ?? '-')) . '</td><td>' . $h($roles !== '' ? $roles : '-') . '</td>'
                . '<td><span class="badge ' . (!empty($u['active']) ? 'active' : 'inactive') . '">' . (!empty($u['active']) ? 'فعال' : 'غیرفعال') . '</span></td>'
                . '<td>' . $h((string)($u['last_login_at'] ?? '-')) . '</td><td>';
            if ($self) {
                echo '<span class="muted small">حساب شما</span>';
            } else {
                $csrf = Security::csrfToken();
                $roleOptions = '';
                foreach (self::ROLES as $r) $roleOptions .= '<option value="' . $r . '">' . $r . '</option>';
                echo '<form method="post" action="/admin/users/' . $id . '/role" class="inline"><input type="hidden" name="_csrf" value="' . $h($csrf) . '">'
                    . '<select name="role" style="width:auto;display:inline-block">' . $roleOptions . '</select><button class="btn" type="submit">نقش</button></form> ';
                echo '<form method="post" action="/admin/users/' . $id . '/active" class="inline"><input type="hidden" name="_csrf" value="' . $h($csrf) . '">'
                    . '<input type="hidden" name="active" value="' . (!empty($u['active']) ? '0' : '1') . '"><button class="btn ' . (!empty($u['active']) ? 'danger' : '') . '" type="submit">' . (!empty($u['active']) ? 'غیرفعال' : 'فعال') . '</button></form> ';
                echo '<form method="post" action="/admin/users/' . $id . '/revoke" class="inline"><input type="hidden" name="_csrf" value="' . $h($csrf) . '"><button class="btn" type="submit">خروج همه نشست‌ها</button></form> ';
                echo '<a class="btn" href="/admin/users/' . $id . '/password">تعیین رمز</a>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div></main>' . AdminView::foot();
        exit;
    }

    private static function renderCreate(): void {
        $h = fn(string $s): string => Security::h($s);
        $csrf = Security::csrfToken();
        header('Content-Type: text/html; charset=utf-8');
        echo AdminView::head('کاربر جدید');
        echo '<main><header class="bar"><div><h1>ایجاد کاربر مدیر</h1><p class="muted">رمز فقط یک‌بار وارد می‌شود و هش می‌شود.</p></div><a class="btn" href="/admin/users">بازگشت</a></header>'
            . '<form method="post" action="/admin/users/create" class="card" autocomplete="off">'
            . '<input type="hidden" name="_csrf" value="' . $h($csrf) . '">'
            . '<div class="field-grid">'
            . '<label>نام کاربری<input name="username" required pattern="[a-z0-9][a-z0-9._-]{2,99}" maxlength="100" autocomplete="username"></label>'
            . '<label>نام نمایشی<input name="name" required maxlength="160"></label>'
            . '<label>ایمیل (اختیاری)<input name="email" type="email" maxlength="190"></label>'
            . '<label>نقش<select name="role"><option value="editor">editor</option><option value="content_manager">content_manager</option><option value="super_admin">super_admin</option></select></label>'
            . '<label>رمز عبور (حداقل ۱۲ کاراکتر)<input name="password" type="password" required minlength="12" autocomplete="new-password"></label>'
            . '</div><button class="btn primary" type="submit">ایجاد کاربر</button></form></main>' . AdminView::foot();
        exit;
    }
}
