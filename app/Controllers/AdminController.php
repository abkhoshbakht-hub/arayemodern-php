<?php
declare(strict_types=1);

namespace Araye\Controllers;

use Araye\Auth;
use Araye\Database;
use Araye\Logger;
use Araye\RateLimiter;
use Araye\Security;
use PDO;

final class AdminController {
    private const SESSION_KEY = 'am_admin_user_id';
    private const SESSION_SID = 'am_admin_session_id';
    private const LOGIN_MAX = 5;
    private const LOGIN_WINDOW = 900;

    public static function handle(string $uri, string $method): void {
        $uri = rtrim($uri, '/') ?: '/admin';
        // Only real routes below. Everything else admin-related → require auth then 404, never public static.
        Security::startSession();

        // --- GET /admin/login --- (already-authenticated users go to dashboard)
        if ($uri === '/admin/login' && $method === 'GET') {
            if (self::loggedInUser()) { header('Location: /admin', true, 303); exit; }
            self::renderLogin(); return;
        }

        // --- POST /admin/login ---
        if ($uri === '/admin/login' && $method === 'POST') { self::doLogin(); return; }

        // --- POST /admin/logout --- (always CSRF for admin POST)
        if ($uri === '/admin/logout' && $method === 'POST') {
            self::requireCsrf();
            $db = self::db();
            $sid = (string)($_SESSION[self::SESSION_SID] ?? '');
            if ($sid !== '') { try { Auth::logout($db, $sid); } catch (\Throwable $e) { Logger::error('logout failed: ' . $e->getMessage()); } }
            // audit logout (if db + user available); no secrets.
            try { $uid = (int)($_SESSION[self::SESSION_KEY] ?? 0); if ($uid && $db) Auth::audit($db, $uid, 'logout', 'user', (string)$uid, null, Security::clientIp()); } catch (\Throwable) {}
            // invalidate session id + destroy
            $_SESSION = [];
            if (ini_get('session.use_cookies')) { $p = session_get_cookie_params(); setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']); }
            session_destroy();
            Security::startSession();
            header('Location: /admin/login', true, 303); exit;
        }

        // --- everything else requires auth ---
        $session = self::requireAuth(); // redirects to login if not
        $db = self::db();
        if (!$db) { http_response_code(503); header('Content-Type: text/html; charset=utf-8'); echo self::dbErrorPage(); exit; }

        // prevent unauthenticated admin static serving for any /admin/* not matched: require auth already.

        // --- GET /admin ---
        if ($uri === '/admin' && $method === 'GET') { self::dashboard($db, $session); return; }

        // --- pages (three-language CRUD + publish/archive; server auth + CSRF + RBAC + audit) ---
        if ($uri === '/admin/pages' || str_starts_with($uri, '/admin/pages/')) {
            \Araye\Controllers\PageController::handle($uri, $method, $db, $session); return;
        }

        // Unknown admin route -> 404 but still authenticated. Never serve admin static public.
        http_response_code(404); header('Content-Type: text/html; charset=utf-8'); echo '<!DOCTYPE html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>۴۰۴</title><body><p>صفحه مدیریت یافت نشد.</p></body></html>'; exit;
    }

    // ---------- auth ----------
    private static function doLogin(): void {
        // CSRF mandatory for admin POST (login uses pre-session token).
        self::requireCsrf();
        $ip = Security::clientIp();
        $username = trim((string)($_POST['username'] ?? ''));
        // NEVER log password. Do not put password in URL. read once from POST.
        $password = (string)($_POST['password'] ?? '');

        // same-origin check for admin POST if Origin present.
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        if (!Security::sameOrigin($origin, $_SERVER['HTTP_HOST'] ?? null)) { http_response_code(403); echo self::renderLoginPage('درخواست غیرمجاز است.', $username); exit; }

        // rate limit FAILED login per IP + normalized username. Check blocked BEFORE auth.
        $rateDir = dirname(__DIR__, 2) . '/storage/ratelimit';
        $limitKey = self::loginKey($ip, $username);
        if (RateLimiter::isBlocked('admin_login_failed', $limitKey, self::LOGIN_MAX, self::LOGIN_WINDOW, $rateDir)) {
            $db = self::db();
            if ($db) { try { Auth::audit($db, null, 'login_failed', 'user', null, ['username'=>self::normalizeUsername($username),'reason'=>'rate_limited'], $ip); } catch (\Throwable) {} }
            // do not reveal username existence or internals.
            http_response_code(429); echo self::renderLoginPage('تعداد تلاش‌ها زیاد است؛ ۱۵ دقیقه صبر کنید.', $username); exit;
        }

        $db = self::db();
        if (!$db) { http_response_code(503); echo self::renderLoginPage('اتصال دیتابیس برقرار نشد.', $username); exit; }

        $result = null;
        try { $result = Auth::login($db, $username, $password, $ip, (string)($_SERVER['HTTP_USER_AGENT'] ?? '')); }
        catch (\Throwable $e) { Logger::error('login error: ' . $e->getMessage()); }

        if (!$result) {
            // record failed attempt ONLY after authentication failure.
            RateLimiter::recordFailure('admin_login_failed', $limitKey, self::LOGIN_WINDOW, $rateDir);
            try { Auth::audit($db, null, 'login_failed', 'user', null, ['username'=>self::normalizeUsername($username)], $ip); } catch (\Throwable) {}
            http_response_code(401); echo self::renderLoginPage('نام کاربری یا رمز عبور نادرست است.', $username); exit;
        }

        // successful login clears/resets failed-attempt counter.
        RateLimiter::clear('admin_login_failed', $limitKey, $rateDir);

        // session fixation: regenerate id after successful login. Also revoke old admin sid if any.
        $oldSid = (string)($_SESSION[self::SESSION_SID] ?? '');
        if ($oldSid !== '') { try { Auth::logout($db, $oldSid); } catch (\Throwable) {} }
        session_regenerate_id(true);

        // store only server-side session id + user id in PHP session; DB session id separate.
        $_SESSION[self::SESSION_KEY] = (int)$result['user']['id'];
        $_SESSION[self::SESSION_SID] = $result['session_id'];
        // CSRF token tied to this session; regenerate after login.
        $_SESSION['csrf'] = Security::randomToken(32);
        // password never stored in session. no secrets.
        header('Location: /admin', true, 303); exit;
    }

    private static function normalizeUsername(string $username): string { return mb_strtolower(trim($username), 'UTF-8'); }

    /** Safe combined key: IP + normalized username; hashed; no raw data stored. */
    private static function loginKey(string $ip, string $username): string { return hash('sha256', $ip . "\0" . self::normalizeUsername($username)); }

    /** @return array<string,mixed>|null */
    private static function loggedInUser(): ?array {
        Security::startSession();
        $uid = (int)($_SESSION[self::SESSION_KEY] ?? 0);
        $sid = (string)($_SESSION[self::SESSION_SID] ?? '');
        if ($uid <= 0 || $sid === '') return null;
        $db = self::db(); if (!$db) return null;
        try { $s = Auth::session($db, $sid); if (!$s || (int)$s['user_id'] !== $uid) return null; return $s; } catch (\Throwable) { return null; }
    }

    private static function renderLogin(): void {
        http_response_code(200); header('Content-Type: text/html; charset=utf-8'); echo self::renderLoginPage('', ''); exit;
    }

    private static function requireCsrf(): void {
        $token = (string)($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!Security::csrfValid($token)) { http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); echo 'CSRF token invalid'; exit; }
    }

    /** @return array{user_id:int,session_id:string,roles:array<string>} */
    private static function requireAuth(): array {
        $uid = (int)($_SESSION[self::SESSION_KEY] ?? 0);
        $sid = (string)($_SESSION[self::SESSION_SID] ?? '');
        if ($uid <= 0 || $sid === '') { header('Location: /admin/login', true, 303); exit; }
        $db = self::db();
        if (!$db) { http_response_code(503); echo self::dbErrorPage(); exit; }
        // validate server-side session + active user; do not trust client.
        $session = Auth::session($db, $sid);
        if (!$session || (int)$session['user_id'] !== $uid) { $_SESSION = []; header('Location: /admin/login', true, 303); exit; }
        $roles = self::rolesFor($db, $uid);
        return ['user_id'=>$uid,'session_id'=>$sid,'roles'=>$roles];
    }

    /** @param array<string> $roles */
    private static function requireSuperAdmin(array $roles): void {
        if (!in_array(Auth::ROLE_SUPER_ADMIN, $roles, true)) { http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); echo 'Forbidden'; exit; }
    }

    /** RBAC server-side. Example hook for future admin POST routes. */
    private static function requirePermission(PDO $db, int $userId, string $permission): void {
        if (!Auth::can($db, $userId, $permission)) { http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); echo 'Forbidden'; exit; }
    }

    /** @return array<string> */
    private static function rolesFor(PDO $db, int $userId): array {
        try { $q = $db->prepare('SELECT r.slug FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=?'); $q->execute([$userId]); return array_map('strval', $q->fetchAll(PDO::FETCH_COLUMN)); }
        catch (\Throwable) { return []; }
    }

    private static function db(): ?PDO { try { return Database::connect(); } catch (\Throwable $e) { Logger::error('admin db: ' . $e->getMessage()); return null; } }

    // ---------- dashboard ----------
    private static function dashboard(PDO $db, array $session): void {
        $stats = ['inquiries'=>0,'inquiries_new'=>0,'pages'=>0,'content'=>0,'draft'=>0,'published'=>0,'archived'=>0,'users'=>0,'users_active'=>0];
        $recentAdmin = []; $recentInquiries = [];
        try {
            $stats['inquiries'] = (int)$db->query('SELECT COUNT(*) FROM inquiries')->fetchColumn();
            $stats['inquiries_new'] = (int)$db->query("SELECT COUNT(*) FROM inquiries WHERE status='new'")->fetchColumn();
            $stats['pages'] = (int)$db->query("SELECT COUNT(*) FROM content_items WHERE type='page'")->fetchColumn();
            $stats['content'] = (int)$db->query('SELECT COUNT(*) FROM content_items')->fetchColumn();
            $stats['draft'] = (int)$db->query("SELECT COUNT(*) FROM content_items WHERE status='draft'")->fetchColumn();
            $stats['published'] = (int)$db->query("SELECT COUNT(*) FROM content_items WHERE status='published'")->fetchColumn();
            $stats['archived'] = (int)$db->query("SELECT COUNT(*) FROM content_items WHERE status='archived'")->fetchColumn();
            $stats['users'] = (int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
            $stats['users_active'] = (int)$db->query('SELECT COUNT(*) FROM users WHERE active=1')->fetchColumn();
            $recentAdmin = $db->query('SELECT id,user_id,action,entity,entity_id,created_at FROM audit_log ORDER BY id DESC LIMIT 10')->fetchAll();
            $recentInquiries = $db->query('SELECT id,name,service,status,created_at FROM inquiries ORDER BY id DESC LIMIT 5')->fetchAll();
        } catch (\Throwable $e) { Logger::error('dashboard query: ' . $e->getMessage()); }

        $isSuper = in_array(Auth::ROLE_SUPER_ADMIN, $session['roles'], true);
        $h = fn(string $s): string => Security::h($s);
        header('Content-Type: text/html; charset=utf-8');
        $csrf = Security::csrfToken();
        $html = self::layoutStart('داشبورد مدیریت آرایه مدرن', $h);
        $html .= '<header class="bar"><div><h1>داشبورد مدیریت</h1><p class="muted">اطلاعات از دیتابیس واقعی؛ بدون آمار ساختگی.</p></div>'
            . '<form method="post" action="/admin/logout" class="inline" onsubmit="var b=this.querySelector(\'button\');if(b)b.disabled=true;">'
            . '<input type="hidden" name="_csrf" value="' . $h($csrf) . '"><button class="btn" type="submit">خروج</button></form></header>';
        $html .= '<section class="grid">'
            . self::stat('درخواست‌های استعلام', $stats['inquiries'], $h) . self::stat('استعلام‌های جدید', $stats['inquiries_new'], $h)
            . self::stat('صفحات', $stats['pages'], $h) . self::stat('کل محتوا', $stats['content'], $h)
            . self::stat('پیش‌نویس', $stats['draft'], $h) . self::stat('منتشرشده', $stats['published'], $h)
            . self::stat('بایگانی', $stats['archived'], $h) . self::stat('کاربران', $stats['users'], $h)
            . self::stat('کاربران فعال', $stats['users_active'], $h) . '</section>';
        // recent admin activity
        $html .= '<section class="card"><h2>فعالیت‌های اخیر مدیران</h2><table><thead><tr><th>شناسه</th><th>کاربر</th><th>عملیات</th><th>موجودیت</th><th>زمان</th></tr></thead><tbody>';
        if (!$recentAdmin) $html .= '<tr><td colspan="5" class="muted">فعالیتی ثبت نشده.</td></tr>';
        foreach ($recentAdmin as $r) { $html .= '<tr><td>' . $h((string)$r['id']) . '</td><td>' . $h((string)($r['user_id'] ?? '-')) . '</td><td>' . $h((string)$r['action']) . '</td><td>' . $h((string)($r['entity'] ?? '-')) . '</td><td>' . $h((string)$r['created_at']) . '</td></tr>'; }
        $html .= '</tbody></table></section>';
        // recent inquiries
        $html .= '<section class="card"><h2>آخرین درخواست‌های استعلام</h2><table><thead><tr><th>شناسه</th><th>نام</th><th>خدمت</th><th>وضعیت</th><th>تاریخ</th></tr></thead><tbody>';
        if (!$recentInquiries) $html .= '<tr><td colspan="5" class="muted">درخواستی ثبت نشده.</td></tr>';
        foreach ($recentInquiries as $r) { $html .= '<tr><td>' . $h((string)$r['id']) . '</td><td>' . $h((string)$r['name']) . '</td><td>' . $h((string)($r['service'] ?? '-')) . '</td><td>' . $h((string)$r['status']) . '</td><td>' . $h((string)$r['created_at']) . '</td></tr>'; }
        $html .= '</tbody></table></section>';
        $html .= '<p class="muted">نقش‌های شما: ' . $h(implode(', ', $session['roles'])) . ' · ' . ($isSuper ? 'مدیر اصلی' : 'دسترسی محدود') . '</p>';
        $html .= self::layoutEnd();
        echo $html; exit;
    }

    private static function stat(string $label, int $value, callable $h): string { return '<div class="card stat"><b>' . $value . '</b><span>' . $h($label) . '</span></div>'; }

    // ---------- views ----------
    private static function renderLoginPage(string $error, string $username): string {
        Security::startSession();
        $h = fn(string $s): string => Security::h($s);
        $csrf = Security::csrfToken();
        $safeUser = $h($username);
        return self::layoutStart('ورود به پنل مدیریت آرایه مدرن', $h, true)
            . '<main class="login-wrap"><section class="card login-card"><div class="brand">آرایه مدرن</div><h1>ورود مدیر</h1><p class="muted">پنل مدیریت محتوا و استعلام‌ها</p>'
            . ($error !== '' ? '<p class="alert err" role="alert">' . $h($error) . '</p>' : '')
            . '<form method="post" action="/admin/login" autocomplete="off" id="loginForm" onsubmit="var b=this.querySelector(\'button[type=submit]\');if(b){b.disabled=true;b.textContent=\'در حال ورود…\';}">'
            . '<input type="hidden" name="_csrf" value="' . $h($csrf) . '">'
            . '<label>نام کاربری<input name="username" value="' . $safeUser . '" required autofocus autocomplete="username" inputmode="text"></label>'
            . '<label>رمز عبور<input name="password" type="password" required autocomplete="current-password"></label>'
            . '<button class="btn primary" type="submit">ورود</button></form>'
            . '<p class="muted small">رمز عبور در URL یا لاگ ذخیره نمی‌شود. هیچ حساب پیش‌فرض نیست.</p></section></main>'
            . self::layoutEnd();
    }

    private static function layoutStart(string $title, callable $h, bool $login = false): string {
        $rtl = true;
        return '<!DOCTYPE html><html lang="fa" dir="' . ($rtl ? 'rtl' : 'ltr') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . $h($title) . '</title>'
            . '<style>' . self::css() . '</style></head><body class="' . ($login ? 'login-page' : 'admin-page') . '">';
    }
    private static function layoutEnd(): string { return '</body></html>'; }

    private static function css(): string {
        return ':root{--bg:#f5f6f8;--card:#fff;--text:#0f172a;--muted:#64748b;--brand:#0f3b3e;--brand2:#1f8a8c;--border:#e2e8f0;--danger:#b42318}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--text);font-family:Tahoma,Vazirmatn,system-ui,sans-serif;line-height:1.7}.admin-page{padding:24px}.login-page{min-height:100vh;display:grid;place-items:center;padding:16px}.login-wrap{width:100%;max-width:420px}.card{background:var(--card);border:1px solid var(--border);border-radius:16px;padding:20px;margin:16px 0;box-shadow:0 8px 24px rgba(15,23,42,.06)}.login-card{width:100%}.brand{font-weight:800;color:var(--brand2);margin-bottom:8px}h1{font-size:1.5rem;margin:.2rem 0}h2{font-size:1.1rem;margin:.2rem 0 12px}.muted{color:var(--muted)}.small{font-size:.85rem}.alert{padding:10px 12px;border-radius:10px}.alert.err{background:#fef3f2;color:var(--danger);border:1px solid #fecdca}label{display:block;margin:12px 0;font-weight:600}input{width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:10px;font:inherit;margin-top:4px}.btn{border:1px solid var(--border);background:var(--card);border-radius:10px;padding:9px 14px;cursor:pointer;font-weight:700;color:var(--text)}.btn.primary{background:var(--brand);color:#fff;border-color:var(--brand)}.btn[disabled]{opacity:.6;cursor:not-allowed}.bar{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.inline{margin:0}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px}.stat b{display:block;font-size:1.6rem}.stat span{color:var(--muted)}table{width:100%;border-collapse:collapse;font-size:.92rem}th,td{text-align:start;padding:8px 10px;border-bottom:1px solid var(--border);vertical-align:top}th{color:var(--muted)}@media(max-width:600px){.admin-page{padding:12px}.card{padding:14px}.grid{grid-template-columns:1fr 1fr}}';
    }

    private static function dbErrorPage(): string { return '<!DOCTYPE html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>خطای دیتابیس</title><body style="font-family:Tahoma;padding:24px"><h1>اتصال دیتابیس برقرار نشد</h1><p>پنل مدیریت بدون دیتابیس قابل استفاده نیست. آمار ساختگی نمایش داده نمی‌شود.</p></body></html>'; }
}
